<?php

namespace App\Support\Billetterie;

use App\Enums\Fonction;
use App\Enums\StatutTournoi;
use App\Models\Billet;
use App\Models\JournalAction;
use App\Models\Organisation;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;

/**
 * Contrôle des billets sans connexion (cahier des charges, absent de Mondialito Sports). Le téléphone du contrôleur
 * télécharge la liste des billets, signée pour lui ; il envoie ses entrées dès que le réseau revient.
 *
 * La liste ne contient que l'empreinte des codes : un téléphone perdu ne permet pas de fabriquer de QR code.
 */
final class ControleHorsLigne
{
    /** Le téléphone refuse une liste plus ancienne. */
    public const VALIDITE_HEURES = 24;

    /** Les entrées faites avec une liste s'envoient encore pendant ce délai. */
    public const ENVOI_JOURS = 7;

    public static function estPermis(Organisation $organisation, User $agent): bool
    {
        return ($organisation->roleDe($agent)?->peutControler() ?? false) && $organisation->aLaFonction(Fonction::Billetterie);
    }

    /**
     * Billets des tournois qui ne sont ni terminés ni annulés.
     *
     * @return array{emise_at: int, signature: string, billets: list<array{n: string, c: string, t: string, o: string, s: string}>}
     */
    public static function liste(Organisation $organisation, User $agent): array
    {
        $emise = now()->getTimestamp();
        $billets = Billet::query()->with('offre.tournoi')
            ->whereHas('offre.tournoi', fn (Builder $query) => $query->whereNotIn('statut', [StatutTournoi::Termine, StatutTournoi::Annule]))
            ->orderBy('id')->get();

        return [
            'emise_at' => $emise,
            'signature' => self::signer($organisation, $agent, $emise),
            'billets' => $billets->map(fn (Billet $billet): array => [
                'n' => $billet->numero, 'c' => hash('sha256', $billet->code), 't' => $billet->titulaire,
                'o' => $billet->offre->libelle.' · '.$billet->offre->tournoi->nom, 's' => $billet->statut,
            ])->values()->all(),
        ];
    }

    public static function signatureValide(Organisation $organisation, User $agent, int $emise, string $signature): bool
    {
        return hash_equals(self::signer($organisation, $agent, $emise), $signature)
            && $emise >= now()->subDays(self::ENVOI_JOURS)->getTimestamp();
    }

    /**
     * Enregistre une entrée. Renvoyer deux fois la même est sans effet : la réponse a pu se perdre en route.
     *
     * @param  array{numero: string, a: int, hors_ligne: bool}  $entree
     * @return array{numero: string, etat: string, message: string}
     */
    public static function enregistrer(array $entree, User $agent, int $emise): array
    {
        $billet = Billet::query()->where('numero', $entree['numero'])->first();

        if ($billet === null) {
            return ['numero' => $entree['numero'], 'etat' => 'inconnu', 'message' => 'Billet inconnu.'];
        }

        // Heure de l'entrée, jamais avant la remise de la liste ni dans le futur.
        $heure = Carbon::createFromTimestamp(max($emise, min($entree['a'], now()->getTimestamp())), config('app.timezone'));
        $pris = Billet::query()->whereKey($billet->id)->where('statut', 'valide')->update(['statut' => 'utilise', 'utilise_at' => $heure, 'controle_par' => $agent->id]);
        $billet->refresh();

        if ($pris === 1 || ($billet->statut === 'utilise' && (int) $billet->controle_par === $agent->id && $billet->utilise_at?->equalTo($heure))) {
            return ['numero' => $billet->numero, 'etat' => 'ok', 'message' => 'Entrée validée pour '.$billet->titulaire.'.'];
        }

        $message = $billet->statut === 'annule' ? 'Billet annulé.' : 'Billet déjà utilisé le '.$billet->utilise_at?->translatedFormat('j F à H\hi').'.';

        // Accepté sans connexion alors qu'il ne devait pas l'être : l'organisation doit le savoir.
        if ($entree['hors_ligne']) {
            self::noter($billet, 'Billet '.$billet->numero.' accepté sans connexion le '.$heure->translatedFormat('j F à H\hi').' alors qu’il était '.($billet->statut === 'annule' ? 'annulé' : 'déjà utilisé'));
        }

        return ['numero' => $billet->numero, 'etat' => 'refuse', 'message' => $message];
    }

    private static function noter(Billet $billet, string $details): void
    {
        if (! JournalAction::query()->where('action', 'billetterie')->where('details', $details)->exists()) {
            JournalAction::noter((int) $billet->organisation_id, 'billetterie', $details);
        }
    }

    private static function signer(Organisation $organisation, User $agent, int $emise): string
    {
        return hash_hmac('sha256', 'controle|'.$organisation->id.'|'.$agent->id.'|'.$emise, (string) config('app.key'));
    }
}
