<?php

namespace App\Support\Ventes;

use App\Enums\RoleOrganisation;
use App\Models\CompteEncaissement;
use App\Models\Ecriture;
use App\Models\JournalAction;
use App\Models\Organisation;
use App\Models\Paiement;
use App\Models\Reglage;
use App\Models\Retrait;
use App\Models\User;
use App\Support\OrganisationCourante;
use App\Support\Organisations\DemandeAcces;
use App\Support\Paiements\PasserellePortefeuille;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Portefeuille d'une organisation. Rien n'est stocké : le solde se calcule depuis le registre des ventes et les
 * retraits, il ne peut donc pas s'en écarter.
 */
final class Portefeuille
{
    /**
     * Choisi comme moyen d'encaissement, ou déjà utilisé.
     */
    public static function estOuvert(Organisation $organisation): bool
    {
        return app(OrganisationCourante::class)->pour($organisation, fn (): bool => CompteEncaissement::query()->where('moyen', 'portefeuille')->exists() || self::ecritures()->exists());
    }

    /**
     * Une vente reste « en attente » le délai réglé dans la console ; son remboursement suit le même sort. Un solde
     * négatif (remboursement après retrait) se comble avec les ventes suivantes.
     *
     * @return array{disponible: int, attente: int, retraits: int, verse: int}
     */
    public static function solde(Organisation $organisation): array
    {
        return app(OrganisationCourante::class)->pour($organisation, function (): array {
            $limite = now()->subHours((int) Reglage::lire('portefeuille')['delai_heures']);
            $total = (int) self::ecritures()->sum('net');
            $attente = (int) self::ecritures()->whereHas('paiement', fn (Builder $query) => $query->where('paye_at', '>', $limite))->sum('net');
            $retraits = (int) Retrait::query()->where('statut', 'demande')->sum('montant');
            $verse = (int) Retrait::query()->where('statut', 'verse')->sum('montant');

            return ['disponible' => $total - $attente - $retraits - $verse, 'attente' => $attente, 'retraits' => $retraits, 'verse' => $verse];
        });
    }

    /**
     * @throws ValidationException
     */
    public static function demanderUnRetrait(Organisation $organisation, User $par, int $montant, string $operateur, string $numero, string $titulaire): Retrait
    {
        abort_unless($organisation->roleDe($par) === RoleOrganisation::Proprietaire, 403);
        self::exiger(PasserellePortefeuille::estAutorisee(), 'Les retraits ne sont pas ouverts.');
        self::exiger(Identite::estVerifiee($organisation), 'Faites d’abord vérifier votre identité.');
        self::exiger(isset(Retrait::OPERATEURS[$operateur]), 'Choisissez un opérateur.');
        $numero = (string) preg_replace('/[^\d+]/', '', $numero);
        self::exiger(preg_match('/^\+?\d{8,15}$/', $numero) === 1, 'Ce numéro n’est pas valable.');
        $minimum = (int) Reglage::lire('portefeuille')['retrait_minimum'];
        self::exiger($montant >= max(1, $minimum), 'Le retrait commence à '.Paiement::francs($minimum).'.');

        $retrait = app(OrganisationCourante::class)->pour($organisation, fn (): Retrait => DB::transaction(function () use ($organisation, $par, $montant, $operateur, $numero, $titulaire): Retrait {
            // Deux demandes au même instant ne doivent pas retirer deux fois : l'écriture prend aussi le verrou de SQLite.
            Organisation::query()->whereKey($organisation->id)->update(['updated_at' => now()]);
            Organisation::query()->whereKey($organisation->id)->lockForUpdate()->first();
            self::exiger(! Retrait::query()->where('statut', 'demande')->exists(), 'Un retrait est déjà en cours : attendez qu’il soit traité.');
            $disponible = self::solde($organisation)['disponible'];
            self::exiger($montant <= $disponible, 'Vous pouvez retirer au plus '.Paiement::francs(max(0, $disponible)).'.');

            $retrait = new Retrait;
            $retrait->forceFill(['user_id' => $par->id, 'reference' => 'R-'.Str::upper(Str::random(8)), 'montant' => $montant, 'operateur' => $operateur,
                'numero' => $numero, 'titulaire' => Str::squish($titulaire), 'est_test' => true])->save();

            return $retrait;
        }));

        $texte = Paiement::francs($montant).' vers '.Retrait::OPERATEURS[$operateur].' '.$numero;
        JournalAction::noter($organisation, 'paiement', 'Retrait demandé : '.$texte);
        DemandeAcces::prevenirLOrganisateur($organisation, 'Retrait demandé · '.$retrait->reference, [$texte.'.', 'Si vous n’avez pas fait cette demande, contactez la plateforme tout de suite.']);
        DemandeAcces::prevenirLaPlateforme('Retrait à traiter : '.$organisation->nom, [$texte.' ('.$retrait->reference.').'], '/plateforme/retraits');

        return $retrait;
    }

    /**
     * La plateforme a envoyé l'argent, ou refuse : le montant revient alors dans le portefeuille.
     *
     * @throws ValidationException
     */
    public static function traiter(Retrait $retrait, User $par, bool $verse, ?string $motif = null): void
    {
        abort_unless($par->estSuperAdmin(), 403);
        self::exiger($verse || filled($motif), 'Indiquez le motif du refus.');
        $organisation = Organisation::query()->findOrFail($retrait->organisation_id);

        $pris = app(OrganisationCourante::class)->pour($organisation, fn (): int => Retrait::query()->whereKey($retrait->id)->where('statut', 'demande')
            ->update(['statut' => $verse ? 'verse' : 'refuse', 'motif' => $verse ? null : trim((string) $motif), 'traite_par' => $par->id, 'traite_at' => now()]));
        self::exiger($pris === 1, 'Ce retrait est déjà traité.');

        JournalAction::noter($organisation, 'paiement', 'Retrait '.$retrait->reference.($verse ? ' versé' : ' refusé : '.trim((string) $motif)));
        DemandeAcces::prevenirLOrganisateur($organisation, ($verse ? 'Retrait versé · ' : 'Retrait refusé · ').$retrait->reference, [
            Paiement::francs($retrait->montant).($verse ? ' envoyés vers '.Retrait::OPERATEURS[$retrait->operateur].' '.$retrait->numero.'.' : ' : '.trim((string) $motif).' Le montant est revenu dans votre portefeuille.'),
        ]);
    }

    /**
     * @return Builder<Ecriture>
     */
    private static function ecritures(): Builder
    {
        return Ecriture::query()->whereHas('paiement', fn (Builder $query) => $query->where('passerelle', 'portefeuille'));
    }

    private static function exiger(bool $condition, string $message): void
    {
        if (! $condition) {
            throw ValidationException::withMessages(['retrait' => $message]);
        }
    }
}
