<?php

namespace App\Support\Facturation;

use App\Enums\RoleOrganisation;
use App\Enums\StatutOrganisation;
use App\Mail\MessagePlateforme;
use App\Models\Ecriture;
use App\Models\Facture;
use App\Models\FactureLigne;
use App\Models\Forfait;
use App\Models\JournalAction;
use App\Models\Organisation;
use App\Models\Paiement;
use App\Models\Tournoi;
use App\Models\User;
use App\Support\OrganisationCourante;
use App\Support\Organisations\DemandeAcces;
use App\Support\Organisations\Moderation;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;

/**
 * Facturation des organisateurs (cahier des charges, modèle A) : chaque mois, l'abonnement et la commission des ventes,
 * tirée du registre financier. Impayée, la facture ferme la gestion après 7 jours de grâce ; les pages publiques et
 * l'historique restent consultables.
 */
final class Facturation
{
    public static function estActive(): bool
    {
        return (bool) config('facturation.active');
    }

    /**
     * Facture un mois terminé. Relancer ne facture rien deux fois. Null : rien à payer.
     */
    public static function facturer(Organisation $organisation, CarbonImmutable $mois): ?Facture
    {
        $debut = $mois->startOfMonth();
        abort_unless($debut->addMonth()->lessThanOrEqualTo(now()), 422, 'Ce mois n’est pas terminé.');

        return app(OrganisationCourante::class)->pour($organisation, fn (): ?Facture => DB::transaction(function () use ($organisation, $debut): ?Facture {
            Organisation::query()->whereKey($organisation->id)->lockForUpdate()->first();
            $dejaFacturees = FactureLigne::query()->pluck('cle')->all();
            $lignes = array_filter([...self::lignesAbonnement($organisation, $debut), ...self::ligneCommission($debut)], fn (array $ligne): bool => ! in_array($ligne['cle'], $dejaFacturees, true));
            $abonnement = array_sum(array_column(array_filter($lignes, fn (array $ligne): bool => ! str_starts_with($ligne['cle'], 'commission:')), 'montant'));
            $remises = $abonnement > 0 ? Avantages::remises($organisation->forfait, $abonnement, $debut->format('Y-m')) : [];
            $lignes = [...$lignes, ...array_column($remises, 'ligne')];
            $total = array_sum(array_column($lignes, 'montant'));

            // Total nul ou négatif (plus de remboursements que de ventes) : reporté sur le mois suivant.
            // Un abonnement entièrement offert par une réduction garde sa facture, à zéro et déjà réglée.
            if ($total < 0 || ($total === 0 && $remises === [])) {
                return null;
            }

            $facture = new Facture;
            $facture->forceFill(['numero' => self::nouveauNumero(), 'mois' => $debut->toDateString(), 'total' => $total, 'echeance' => today()->addDays(config('facturation.echeance_jours')),
                ...($total === 0 ? ['statut' => 'payee', 'payee_at' => now(), 'moyen' => 'réduction'] : [])])->save();

            foreach ($lignes as $ligne) {
                (new FactureLigne)->forceFill(['facture_id' => $facture->id, ...$ligne])->save();
            }

            foreach ($remises as ['ligne' => $ligne, 'avantage' => $avantage]) {
                Avantages::consommer($avantage, -$ligne['montant']);
            }

            if ($total === 0) {
                return $facture;
            }

            DB::afterCommit(fn () => self::prevenir($facture, 'Votre facture '.$facture->numero, [
                'Facture de '.$debut->translatedFormat('F Y').' : '.Paiement::francs($facture->total).', à payer avant le '.$facture->echeance->translatedFormat('j F Y').'.',
            ]));

            return $facture;
        }));
    }

    /**
     * Abonnement du mois, selon la période du forfait. Rien sans forfait (pilote) ni pendant la période offerte.
     *
     * @return list<array{cle: string, libelle: string, montant: int}>
     */
    private static function lignesAbonnement(Organisation $organisation, CarbonImmutable $debut): array
    {
        $forfait = $organisation->forfait;
        $fin = $debut->endOfMonth();
        $offert = $organisation->abonnement_offert_jusquau;
        $abonne = $organisation->abonne_at ?? $organisation->created_at;

        if (! $forfait || $forfait->prix <= 0 || $abonne->isAfter($fin)) {
            return [];
        }

        if ($forfait->periode === 'tournoi') {
            return Tournoi::query()->whereBetween('ouvert_at', [$debut, $fin])->where('ouvert_at', '>=', $abonne)->orderBy('id')->get()
                ->filter(fn (Tournoi $tournoi): bool => $offert === null || $tournoi->ouvert_at->isAfter($offert->copy()->endOfDay()))
                ->map(fn (Tournoi $tournoi): array => ['cle' => 'tournoi:'.$tournoi->id, 'libelle' => 'Forfait '.$forfait->nom.' · '.$tournoi->nom, 'montant' => $forfait->prix])->values()->all();
        }

        if ($offert !== null && $offert->copy()->endOfDay()->greaterThanOrEqualTo($fin->startOfDay())) {
            return [];
        }

        // Abonnement annuel : le mois de départ (fin de la période offerte s'il y en a une), puis à chaque anniversaire.
        $depart = $offert !== null && $offert->isAfter($abonne) ? $offert->copy()->addDay() : $abonne;

        if ($forfait->periode === 'an' && $depart->month !== $debut->month) {
            return [];
        }

        return [['cle' => 'abonnement:'.$debut->format('Y-m'), 'montant' => $forfait->prix,
            'libelle' => 'Abonnement '.$forfait->nom.' · '.($forfait->periode === 'an' ? '1 an à partir de ' : '').$debut->translatedFormat('F Y')]];
    }

    /**
     * Commission due depuis le début, moins celle déjà facturée : un remboursement tardif se déduit de lui-même.
     *
     * @return list<array{cle: string, libelle: string, montant: int}>
     */
    private static function ligneCommission(CarbonImmutable $debut): array
    {
        $due = (int) Ecriture::query()->where('est_test', false)
            // Portefeuille : la commission est déjà retenue sur chaque vente.
            ->whereHas('paiement', fn (Builder $query) => $query->where(fn (Builder $query) => $query->whereNull('passerelle')->orWhere('passerelle', '!=', 'portefeuille')))
            ->where('created_at', '<=', $debut->endOfMonth())->sum('commission')
            - (int) FactureLigne::query()->where('cle', 'like', 'commission:%')->sum('montant');

        return $due === 0 ? [] : [['cle' => 'commission:'.$debut->format('Y-m'), 'libelle' => 'Commission sur les ventes en ligne · '.$debut->translatedFormat('F Y'), 'montant' => $due]];
    }

    private static function nouveauNumero(): string
    {
        $prefixe = 'F-'.now()->format('Y').'-';
        $dernier = app(OrganisationCourante::class)->sansFiltre(fn (): ?string => Facture::query()->where('numero', 'like', $prefixe.'%')->lockForUpdate()->orderByDesc('numero')->value('numero'));

        return $prefixe.str_pad((string) ((int) substr((string) $dernier, strlen($prefixe)) + 1), 5, '0', STR_PAD_LEFT);
    }

    /**
     * L'organisateur dit avoir payé : la plateforme vérifie sur son compte avant de confirmer. En attendant, sa gestion
     * ne se ferme pas.
     *
     * @throws ValidationException
     */
    public static function declarer(Facture $facture, User $par, string $transaction): void
    {
        abort_unless(self::peutPayer($par, $facture->organisation), 403);
        $transaction = strtoupper((string) preg_replace('/[^A-Za-z0-9_\-]/', '', $transaction));

        if (strlen($transaction) < 6 || strlen($transaction) > 64) {
            throw ValidationException::withMessages(['transaction' => 'Recopiez le numéro de transaction indiqué sur votre reçu.']);
        }

        app(OrganisationCourante::class)->pour($facture->organisation, function () use ($facture, $transaction): void {
            if (Facture::query()->whereKey($facture->id)->where('statut', 'a_payer')->update(['transaction_declaree' => $transaction, 'declaree_at' => now()]) === 0) {
                throw ValidationException::withMessages(['transaction' => 'Cette facture n’est plus à payer.']);
            }
        });

        self::prevenirLaPlateforme('Paiement déclaré : '.$facture->numero, [$facture->organisation->nom.' déclare avoir payé '.Paiement::francs($facture->total).' (transaction '.$transaction.').']);
    }

    public static function peutPayer(?User $user, Organisation $organisation): bool
    {
        return $user !== null && in_array($organisation->roleDe($user), [RoleOrganisation::Proprietaire, RoleOrganisation::Administrateur], true);
    }

    public static function confirmer(Facture $facture, User $par, string $moyen): void
    {
        self::trancher($facture, $par, ['statut' => 'payee', 'payee_at' => now(), 'moyen' => $moyen], 'Facture '.$facture->numero.' payée');
        self::prevenir($facture, 'Paiement reçu · '.$facture->numero, ['Nous avons bien reçu '.Paiement::francs($facture->total).'. Merci !']);
    }

    public static function annuler(Facture $facture, User $par, string $motif): void
    {
        self::trancher($facture, $par, ['statut' => 'annulee', 'motif_annulation' => trim($motif)], 'Facture '.$facture->numero.' annulée : '.trim($motif));
    }

    /**
     * Paiement déclaré mais introuvable : la facture redevient à payer.
     */
    public static function rejeterLaDeclaration(Facture $facture, User $par): void
    {
        self::trancher($facture, $par, ['declaree_at' => null, 'transaction_declaree' => null], 'Paiement de la facture '.$facture->numero.' introuvable');
        self::prevenir($facture, 'Paiement introuvable · '.$facture->numero, ['Nous n’avons pas trouvé votre paiement de '.Paiement::francs($facture->total).'. Vérifiez le numéro de transaction, puis envoyez-le à nouveau.']);
    }

    /**
     * @param  array<string, mixed>  $changements
     */
    private static function trancher(Facture $facture, User $par, array $changements, string $trace): void
    {
        abort_unless($par->estSuperAdmin(), 403);

        app(OrganisationCourante::class)->pour($facture->organisation, function () use ($facture, $changements, $trace): void {
            if (Facture::query()->whereKey($facture->id)->where('statut', 'a_payer')->update($changements) === 0) {
                throw ValidationException::withMessages(['facture' => 'Cette facture n’est plus à payer.']);
            }

            JournalAction::noter($facture->organisation, 'organisation', $trace);
            self::rouvrir($facture->organisation->refresh());
        });
    }

    /**
     * Relance à l'échéance, puis suspension après les jours de grâce. À lancer chaque jour.
     *
     * @return array{relances: int, suspensions: int}
     */
    public static function suivre(): array
    {
        $bilan = ['relances' => 0, 'suspensions' => 0];
        $enRetard = app(OrganisationCourante::class)->sansFiltre(fn () => Facture::query()->with('organisation')->where('statut', 'a_payer')->whereNull('declaree_at')
            ->whereDate('echeance', '<', today())->orderBy('id')->get());

        foreach ($enRetard as $facture) {
            app(OrganisationCourante::class)->pour($facture->organisation, function () use ($facture, &$bilan): void {
                if ($facture->relancee_at === null) {
                    $facture->forceFill(['relancee_at' => now()])->save();
                    $bilan['relances']++;
                    self::prevenir($facture, 'Facture en retard · '.$facture->numero, [
                        'Votre facture de '.Paiement::francs($facture->total).' n’est pas payée.',
                        'Sans paiement avant le '.$facture->suspensionLe()->translatedFormat('j F Y').', la gestion de votre espace sera fermée. Vos pages publiques resteront visibles.',
                    ]);
                }

                if ($facture->relancee_at->copy()->startOfDay()->addDays(config('facturation.grace_jours'))->isFuture() || $facture->suspensionLe()->isFuture() || $facture->organisation->statut !== StatutOrganisation::Active) {
                    return;
                }

                $facture->organisation->forceFill(['statut' => StatutOrganisation::Suspendue, 'suspendu_at' => now(), 'suspendue_pour_impaye' => true, 'motif_suspension' => 'Facture '.$facture->numero.' impayée'])->save();
                JournalAction::noter($facture->organisation, 'organisation', 'Gestion suspendue : facture '.$facture->numero.' impayée');
                $bilan['suspensions']++;
                self::prevenir($facture, 'Gestion suspendue · facture '.$facture->numero, ['La gestion de votre espace est fermée jusqu’au paiement de '.Paiement::francs($facture->total).'. Vos pages publiques et votre historique restent visibles.']);
            });
        }

        return $bilan;
    }

    /**
     * Tout est payé : l'organisation suspendue pour impayé retrouve sa gestion. Une suspension décidée par la plateforme
     * pour une autre raison reste.
     */
    private static function rouvrir(Organisation $organisation): void
    {
        if (! $organisation->suspendue_pour_impaye || $organisation->statut !== StatutOrganisation::Suspendue
            || Facture::query()->where('statut', 'a_payer')->whereNull('declaree_at')->get()->contains(fn (Facture $facture): bool => $facture->suspensionLe()->isPast())) {
            return;
        }

        $organisation->forceFill(['statut' => StatutOrganisation::Active, 'suspendu_at' => null, 'suspendue_pour_impaye' => false, 'motif_suspension' => null])->save();
        JournalAction::noter($organisation, 'organisation', 'Gestion rouverte : factures payées');
    }

    /**
     * @param  list<string>  $lignes
     */
    private static function prevenir(Facture $facture, string $sujet, array $lignes): void
    {
        $email = Moderation::proprietaire($facture->organisation)?->email;

        if ($email) {
            // La page de la facture s'ouvre même quand la gestion est suspendue.
            rescue(fn () => Mail::to($email)->send(new MessagePlateforme($sujet, $lignes, route('facture', $facture->ulid), 'Voir la facture')));
        }
    }

    /**
     * @param  list<string>  $lignes
     */
    private static function prevenirLaPlateforme(string $sujet, array $lignes): void
    {
        DemandeAcces::prevenirLaPlateforme($sujet, $lignes, '/plateforme/factures');
    }

    /**
     * Prix d'un forfait en toutes lettres, pour l'organisateur.
     */
    public static function prochaineFacture(Organisation $organisation): string
    {
        $offert = $organisation->abonnement_offert_jusquau;

        return match (true) {
            ! self::estActive() => 'La facturation n’est pas encore ouverte : rien ne vous est facturé pour le moment.',
            ! $organisation->forfait instanceof Forfait => 'Vous êtes organisation pilote : aucun abonnement ne vous est facturé.',
            $offert !== null && $offert->copy()->endOfDay()->isFuture() => 'Votre abonnement est offert jusqu’au '.$offert->translatedFormat('j F Y').'.',
            default => 'Votre facture arrive au début de chaque mois : l’abonnement et la commission des ventes du mois écoulé.',
        };
    }
}
