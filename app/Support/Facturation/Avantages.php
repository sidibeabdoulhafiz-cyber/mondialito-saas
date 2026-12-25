<?php

namespace App\Support\Facturation;

use App\Enums\TypeAvantage;
use App\Models\Avantage;
use App\Models\CodePromo;
use App\Models\FactureLigne;
use App\Models\Forfait;
use App\Models\JournalAction;
use App\Models\Organisation;
use App\Models\Reglage;
use App\Models\User;
use App\Support\OrganisationCourante;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Codes promo et récompenses de parrainage : un avantage se donne une seule fois et attend d'être utile.
 */
final class Avantages
{
    /**
     * @throws ValidationException
     */
    public static function utiliserUnCode(Organisation $organisation, User $par, string $saisie): Avantage
    {
        abort_unless(Facturation::peutPayer($par, $organisation), 403);

        return DB::transaction(function () use ($organisation, $saisie): Avantage {
            $code = CodePromo::query()->where('code', CodePromo::normaliser($saisie))->lockForUpdate()->first();
            $courante = app(OrganisationCourante::class);
            $refus = match (true) {
                ! $code || ! $code->estValable() => 'Ce code n’existe pas ou n’est plus valable.',
                $courante->pour($organisation, fn (): bool => Avantage::query()->where('cle', 'code:'.$code->id)->exists()) => 'Vous avez déjà utilisé ce code.',
                $code->max_utilisations !== null && $courante->sansFiltre(fn (): int => Avantage::query()->where('code_promo_id', $code->id)->count()) >= $code->max_utilisations => 'Ce code a déjà été utilisé autant de fois que prévu.',
                default => null,
            };

            if ($refus) {
                throw ValidationException::withMessages(['code' => $refus]);
            }

            return self::donner($organisation, 'code:'.$code->id, 'Code '.$code->code, $code->type, $code->valeur, $code);
        });
    }

    public static function donner(Organisation $organisation, string $cle, string $libelle, TypeAvantage $type, int $valeur, ?CodePromo $code = null): Avantage
    {
        return app(OrganisationCourante::class)->pour($organisation, function () use ($organisation, $cle, $libelle, $type, $valeur, $code): Avantage {
            if ($deja = Avantage::query()->where('cle', $cle)->first()) {
                return $deja;
            }

            $avantage = new Avantage;
            $avantage->forceFill(['cle' => $cle, 'libelle' => $libelle, 'type' => $type, 'valeur' => $valeur, 'code_promo_id' => $code?->id, 'forfait_id' => $code?->forfait_id])->save();
            JournalAction::noter($organisation, 'organisation', 'Avantage reçu, '.$libelle.' : '.$type->decrire($valeur));
            self::appliquerLesMois($organisation);

            return $avantage->refresh();
        });
    }

    /**
     * Mois offerts : ils s'ajoutent après la période offerte ou déjà payée. Tant que le forfait est gratuit, ils attendent.
     */
    public static function appliquerLesMois(Organisation $organisation): void
    {
        $forfait = $organisation->refresh()->forfait;

        if (! $forfait || $forfait->prix <= 0) {
            return;
        }

        app(OrganisationCourante::class)->pour($organisation, function () use ($organisation, $forfait): void {
            foreach (self::enAttente($forfait, [TypeAvantage::Mois]) as $avantage) {
                $paye = FactureLigne::query()->where('cle', 'like', 'abonnement:%')->orderByDesc('cle')->value('cle');
                $finPayee = $paye ? CarbonImmutable::parse(substr($paye, 11).'-01')->addMonthsNoOverflow($forfait->periode === 'an' ? 12 : 1)->subDay() : null;
                $depart = collect([today()->toImmutable(), $organisation->abonnement_offert_jusquau?->toImmutable(), $finPayee])->filter()->max();
                $organisation->forceFill(['abonnement_offert_jusquau' => $depart->addMonthsNoOverflow($avantage->valeur)->toDateString()])->save();
                $avantage->forceFill(['consomme' => $avantage->valeur, 'utilise_at' => now()])->save();
            }
        });
    }

    /**
     * Réductions sur les lignes d'abonnement d'une facture, sans jamais dépasser leur montant.
     *
     * @return list<array{ligne: array{cle: string, libelle: string, montant: int}, avantage: Avantage}>
     */
    public static function remises(Forfait $forfait, int $abonnement, string $mois): array
    {
        $remises = [];

        foreach (self::enAttente($forfait, [TypeAvantage::Pourcent, TypeAvantage::Montant]) as $avantage) {
            $montant = min($abonnement, $avantage->type === TypeAvantage::Pourcent ? intdiv($abonnement * min(100, $avantage->valeur), 100) : $avantage->valeur - $avantage->consomme);

            if ($montant <= 0) {
                continue;
            }

            $abonnement -= $montant;
            $remises[] = ['ligne' => ['cle' => 'remise:'.$avantage->id.':'.$mois, 'libelle' => 'Réduction · '.$avantage->libelle, 'montant' => -$montant], 'avantage' => $avantage];
        }

        return $remises;
    }

    /**
     * Une réduction en % sert une fois ; un montant sert jusqu'à son dernier franc.
     */
    public static function consommer(Avantage $avantage, int $montant): void
    {
        $avantage->consomme = $avantage->type === TypeAvantage::Pourcent ? $avantage->valeur : $avantage->consomme + $montant;
        $avantage->forceFill(['utilise_at' => $avantage->consomme >= $avantage->valeur ? now() : null])->save();
    }

    /**
     * Récompenses du parrain et du filleul, au moment réglé dans la console (« validation » ou « tournoi »).
     */
    public static function recompenserLeParrainage(?Organisation $filleule, string $moment): void
    {
        $regle = Reglage::lire('parrainage');

        if (! $filleule?->parrainee_par_id || ! $regle['actif'] || $regle['declencheur'] !== $moment) {
            return;
        }

        $parrain = Organisation::query()->find($filleule->parrainee_par_id);
        $courante = app(OrganisationCourante::class);

        if (! $parrain || $courante->pour($filleule, fn (): bool => Avantage::query()->where('cle', 'filleul')->exists())
            || $courante->pour($parrain, fn (): bool => Avantage::query()->where('cle', 'parrain:'.$filleule->id)->exists())) {
            return;
        }

        if ((int) $regle['filleul_valeur'] > 0) {
            self::donner($filleule, 'filleul', 'Bienvenue, invité par '.$parrain->nom, TypeAvantage::from($regle['filleul_type']), (int) $regle['filleul_valeur']);
        }

        $recus = $courante->pour($parrain, fn (): int => Avantage::query()->where('cle', 'like', 'parrain:%')->count());

        if ((int) $regle['parrain_valeur'] > 0 && (blank($regle['plafond']) || $recus < (int) $regle['plafond'])) {
            self::donner($parrain, 'parrain:'.$filleule->id, 'Parrainage de '.$filleule->nom, TypeAvantage::from($regle['parrain_type']), (int) $regle['parrain_valeur']);
        }
    }

    /**
     * @param  list<TypeAvantage>  $types
     * @return iterable<Avantage>
     */
    private static function enAttente(Forfait $forfait, array $types): iterable
    {
        return Avantage::query()->whereNull('utilise_at')->whereIn('type', array_column($types, 'value'))
            ->where(fn ($query) => $query->whereNull('forfait_id')->orWhere('forfait_id', $forfait->id))->orderBy('id')->get();
    }
}
