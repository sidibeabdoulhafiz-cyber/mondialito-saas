<?php

namespace App\Support\Ventes;

use App\Mail\MessagePlateforme;
use App\Models\Affilie;
use App\Models\CommandeBillet;
use App\Models\EmailJournal;
use App\Models\GainAffilie;
use App\Models\JournalAction;
use App\Models\Paiement;
use App\Models\User;
use App\Support\Organisations\Staff;
use App\Support\Paiements\Acheteur;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Throwable;

/**
 * Affiliation : une personne partage son lien et gagne une part de chaque vente payée. L'organisateur lui verse ses
 * gains lui-même ; la plateforme les compte seulement.
 */
final class Affiliation
{
    public const COOKIE = 'affilie';

    /**
     * Affilié d'un lien, sauf s'il achète pour lui-même.
     */
    public static function affilie(?string $code, ?Acheteur $client = null): ?Affilie
    {
        $affilie = filled($code) ? Affilie::query()->where('code', $code)->where('est_actif', true)->first() : null;

        return $affilie && $client && filled($affilie->email) && Str::lower($affilie->email) === Str::lower($client->email) ? null : $affilie;
    }

    /**
     * Gain sur une vente qui vient d'être payée. Le taux du jour est figé.
     */
    public static function enregistrer(CommandeBillet $commande, Paiement $paiement): void
    {
        $affilie = $commande->affilie;
        $montant = $affilie ? (int) round($paiement->montant * (float) $affilie->taux / 100) : 0;

        if ($montant > 0) {
            (new GainAffilie)->forceFill(['affilie_id' => $affilie->id, 'paiement_id' => $paiement->id, 'vente' => $paiement->montant, 'montant' => $montant, 'est_test' => $paiement->est_test])->save();
        }
    }

    /**
     * Vente remboursée : le gain pas encore versé tombe.
     */
    public static function annuler(Paiement $paiement): void
    {
        GainAffilie::query()->where('paiement_id', $paiement->id)->where('statut', 'a_verser')->update(['statut' => 'annule']);
    }

    /**
     * L'organisateur a payé son affilié : tout ce qui était dû passe à « versé ».
     *
     * @param  int  $attendu  montant affiché, pour ne pas solder une vente arrivée entre-temps
     */
    public static function noterVerse(Affilie $affilie, User $par, int $attendu): bool
    {
        abort_unless(Staff::peutGerer($par, $affilie->organisation), 403);

        return DB::transaction(function () use ($affilie, $attendu): bool {
            $gains = GainAffilie::query()->where('affilie_id', $affilie->id)->where('statut', 'a_verser')->lockForUpdate()->get();

            if ($gains->isEmpty() || $gains->sum('montant') !== $attendu) {
                return false;
            }

            GainAffilie::query()->whereKey($gains->modelKeys())->update(['statut' => 'verse', 'verse_at' => now()]);
            JournalAction::noter((int) $affilie->organisation_id, 'paiement', 'Gains versés à l’affilié '.$affilie->nom.' : '.Paiement::francs($attendu));

            return true;
        });
    }

    /**
     * Envoie à l'affilié ses deux liens.
     */
    public static function inviter(Affilie $affilie): bool
    {
        if (blank($affilie->email)) {
            return false;
        }

        $sujet = 'Votre lien d’affilié · '.$affilie->organisation->nom;

        try {
            Mail::to($affilie->email)->send(new MessagePlateforme($sujet, [
                $affilie->organisation->nom.' vous propose de vendre ses billets : vous gagnez '.self::taux($affilie).' de chaque vente faite avec votre lien.',
                'Lien à partager : '.$affilie->lienDePartage(),
                'Le bouton ci-dessous ouvre votre page de suivi. Elle est personnelle : ne la partagez pas.',
            ], $affilie->lienDeSuivi(), 'Voir mes ventes'));
            EmailJournal::envoye($affilie->email, $sujet, 'Affiliation');

            return true;
        } catch (Throwable $erreur) {
            report($erreur);
            EmailJournal::echec($affilie->email, $sujet, 'Affiliation', $erreur);

            return false;
        }
    }

    public static function taux(Affilie $affilie): string
    {
        return rtrim(rtrim(number_format((float) $affilie->taux, 2, ',', ' '), '0'), ',').' %';
    }
}
