<?php

namespace App\Support\Affiches;

use App\Enums\TypeAvantage;
use App\Enums\TypeConception;
use App\Filament\Organisateur\Resources\Conceptions\ConceptionResource;
use App\Mail\MessagePlateforme;
use App\Models\Avantage;
use App\Models\Conception;
use App\Models\Organisation;
use App\Models\Paiement;
use App\Models\Tournoi;
use App\Models\User;
use App\Support\OrganisationCourante;
use App\Support\Organisations\DemandeAcces;
use App\Support\Organisations\Moderation;
use App\Support\Organisations\Staff;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/**
 * Visuels conçus par l'équipe de la plateforme : compris selon le forfait, l'impression toujours à part.
 */
final class Conceptions
{
    /**
     * Demandes encore comprises pour ce tournoi ; null = sans limite.
     */
    public static function restantes(Organisation $organisation, Tournoi $tournoi, TypeConception $type): ?int
    {
        $comprises = $organisation->forfait ? $organisation->forfait->conceptionsComprises($type) : null;

        return $comprises === null ? null : max(0, $comprises - Conception::query()->where('tournoi_id', $tournoi->id)->where('type', $type->value)
            ->whereNull('avantage_id')->where('statut', '!=', 'refusee')->count());
    }

    /**
     * Conceptions gagnées par code promo ou parrainage.
     */
    public static function offertes(): int
    {
        return (int) Avantage::query()->where('type', TypeAvantage::Conceptions->value)->whereNull('utilise_at')->get()->sum(fn (Avantage $avantage): int => $avantage->valeur - $avantage->consomme);
    }

    /**
     * Types que l'organisation peut demander aujourd'hui.
     *
     * @return array<string, string>
     */
    public static function types(Organisation $organisation): array
    {
        $offertes = self::offertes() > 0;

        return collect(TypeConception::cases())->filter(fn (TypeConception $type): bool => $offertes || ! $organisation->forfait || $organisation->forfait->conceptionsComprises($type) !== 0)
            ->mapWithKeys(fn (TypeConception $type): array => [$type->value => $type->libelle()])->all();
    }

    /**
     * @throws ValidationException
     */
    public static function demander(Organisation $organisation, User $par, Tournoi $tournoi, TypeConception $type, string $consigne, ?string $impression = null): Conception
    {
        abort_unless(Staff::peutGerer($par, $organisation), 403);

        $conception = DB::transaction(function () use ($organisation, $par, $tournoi, $type, $consigne, $impression): Conception {
            Organisation::query()->whereKey($organisation->id)->lockForUpdate()->first();
            $avantage = null;

            if (self::restantes($organisation, $tournoi, $type) === 0) {
                $avantage = Avantage::query()->where('type', TypeAvantage::Conceptions->value)->whereNull('utilise_at')->orderBy('id')->first();

                if (! $avantage) {
                    throw ValidationException::withMessages(['type' => 'Votre forfait ne comprend pas ou plus cette conception pour ce tournoi.']);
                }

                $avantage->consomme++;
                $avantage->forceFill(['utilise_at' => $avantage->consomme >= $avantage->valeur ? now() : null])->save();
            }

            $conception = new Conception;
            $conception->forceFill(['tournoi_id' => $tournoi->id, 'user_id' => $par->id, 'type' => $type, 'consigne' => trim($consigne), 'impression' => blank($impression) ? null : trim($impression),
                'avantage_id' => $avantage?->id])->save();

            return $conception;
        });

        DemandeAcces::prevenirLaPlateforme('Conception demandée : '.$type->libelle(), [$organisation->nom.' · '.$tournoi->nom, $conception->consigne], '/plateforme/conceptions');

        return $conception;
    }

    public static function livrer(Conception $conception, User $par, UploadedFile $fichier, ?string $message): void
    {
        abort_unless($par->estSuperAdmin(), 403);
        $ancien = $conception->fichier;
        $chemin = $fichier->storeAs('conceptions/'.$conception->organisation_id, $conception->id.'-'.now()->format('YmdHis').'.'.$fichier->guessExtension(), 'local');
        self::ecrire($conception, ['statut' => 'livree', 'fichier' => $chemin, 'reponse' => blank($message) ? null : trim($message), 'livree_at' => now()]);

        if ($ancien) {
            Storage::disk('local')->delete($ancien);
        }

        self::prevenir($conception, 'Votre visuel est prêt', [$conception->type->libelle().' : votre fichier est à télécharger.', ...array_filter([$conception->reponse])]);
    }

    public static function refuser(Conception $conception, User $par, string $motif): void
    {
        abort_unless($par->estSuperAdmin(), 403);

        if ($conception->statut !== 'demandee') {
            throw ValidationException::withMessages(['statut' => 'Cette demande est déjà traitée.']);
        }

        self::ecrire($conception, ['statut' => 'refusee', 'reponse' => trim($motif)]);

        // Une conception offerte puis refusée est rendue.
        if ($conception->avantage_id) {
            app(OrganisationCourante::class)->pour($conception->organisation, function () use ($conception): void {
                $avantage = Avantage::query()->findOrFail($conception->avantage_id);
                $avantage->forceFill(['consomme' => max(0, $avantage->consomme - 1), 'utilise_at' => null])->save();
            });
        }

        self::prevenir($conception, 'Votre demande de visuel', [$conception->type->libelle().' : nous ne pouvons pas la faire.', trim($motif)]);
    }

    /**
     * Prix de l'impression : jamais compris dans un forfait, l'organisateur l'accepte ou non.
     */
    public static function chiffrerLImpression(Conception $conception, User $par, int $prix): void
    {
        abort_unless($par->estSuperAdmin(), 403);
        self::ecrire($conception, ['impression_prix' => $prix, 'impression_acceptee_at' => null]);
        self::prevenir($conception, 'Prix de votre impression', [$conception->impression.' : '.Paiement::francs($prix).'.', 'L’impression commence quand vous acceptez ce prix.']);
    }

    public static function accepterLImpression(Conception $conception, User $par, int $prix): void
    {
        abort_unless(Staff::peutGerer($par, $conception->organisation), 403);

        // Le prix accepté est celui qui était affiché.
        if (Conception::query()->whereKey($conception->id)->where('impression_prix', $prix)->whereNull('impression_acceptee_at')->update(['impression_acceptee_at' => now()]) === 0) {
            throw ValidationException::withMessages(['impression' => 'Ce prix a changé. Rouvrez la page.']);
        }

        DemandeAcces::prevenirLaPlateforme('Impression acceptée', [$conception->organisation->nom.' accepte '.Paiement::francs($prix).' : '.$conception->impression], '/plateforme/conceptions');
    }

    /**
     * @param  array<string, mixed>  $valeurs
     */
    private static function ecrire(Conception $conception, array $valeurs): void
    {
        app(OrganisationCourante::class)->pour($conception->organisation, fn () => $conception->forceFill($valeurs)->save());
    }

    /**
     * @param  list<string>  $lignes
     */
    private static function prevenir(Conception $conception, string $sujet, array $lignes): void
    {
        $email = $conception->user->email ?? Moderation::proprietaire($conception->organisation)?->email;

        if ($email) {
            rescue(fn () => Mail::to($email)->send(new MessagePlateforme($sujet, $lignes, ConceptionResource::getUrl(panel: 'organisateur', tenant: $conception->organisation), 'Ouvrir')));
        }
    }
}
