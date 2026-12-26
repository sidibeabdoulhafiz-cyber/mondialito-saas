<?php

namespace App\Support\Tournois;

use App\Enums\StatutEquipe;
use App\Enums\StatutRencontre;
use App\Enums\TypeBut;
use App\Enums\TypeCarton;
use App\Models\But;
use App\Models\Carton;
use App\Models\Equipe;
use App\Models\Rencontre;
use App\Models\Tournoi;
use Illuminate\Support\Collection;

/**
 * Statistiques d'un tournoi (reprises de Mondialito Sports : StatistiquesCarriere::tournoi) : chiffres clés, buteurs,
 * attaques, défenses, discipline et buts contre son camp. Calculées à la demande sur les matchs publiés et terminés :
 * jamais de chiffre recopié à la main.
 */
final class StatistiquesTournoi
{
    /**
     * @return array{chiffres: array<string, int|float|null>, buteurs: Collection<int, array<string, mixed>>, attaques: Collection<int, array<string, mixed>>, defenses: Collection<int, array<string, mixed>>, discipline: Collection<int, array<string, mixed>>, contre_son_camp: Collection<int, But>}
     */
    public static function de(Tournoi $tournoi): array
    {
        $equipes = $tournoi->equipes()->with('club')->where('statut', StatutEquipe::Inscrite)->get();
        $matchs = $tournoi->rencontres()->publies()->where('statut', StatutRencontre::Termine)->get()->each->setRelation('tournoi', $tournoi);
        $stats = new Statistiques($matchs, $equipes->modelKeys());
        $lignes = $equipes->map(fn (Equipe $equipe): array => ['equipe' => $equipe, ...$stats->equipes[$equipe->id]])->filter(fn (array $ligne): bool => $ligne['joues'] > 0);

        // Buts tirés des scores : un score saisi sans buteur compte ; un forfait n'est pas un but marqué.
        $joues = $matchs->whereNull('forfait');
        $marques = (int) $joues->sum(fn (Rencontre $match): int => (int) $match->score_domicile + (int) $match->score_exterieur);

        // Buteurs et cartons comptent dès leur saisie, même si le match n'est pas fini.
        $publies = $tournoi->rencontres()->publies()->select('id');
        $buts = But::query()->with('joueur')->whereIn('rencontre_id', $publies)->get();
        $cartons = Carton::query()->with('equipe')->whereIn('rencontre_id', $publies)->get();
        $jaunes = fn (Collection $liste): int => $liste->where('type', TypeCarton::Jaune)->count();
        $contreSonCamp = $buts->where('type', TypeBut::ContreSonCamp);

        return [
            'chiffres' => [
                'matchs' => $matchs->count(),
                'buts' => $marques,
                'moyenne' => $joues->isEmpty() ? null : round($marques / $joues->count(), 2),
                'jaunes' => $jaunes($cartons),
                'rouges' => $cartons->count() - $jaunes($cartons),
                'contre_son_camp' => $contreSonCamp->count(),
                'sans_buteur' => $buts->filter(fn (But $but): bool => (bool) $but->joueur?->inconnu)->count(),
            ],
            'buteurs' => FeuilleDeMatch::meilleursButeurs($tournoi),
            'attaques' => $lignes->sortByDesc('buts_marques')->take(5)->values(),
            'defenses' => $lignes->sortBy([fn (array $a, array $b): int => [$a['buts_encaisses'] / $a['joues'], $b['joues']] <=> [$b['buts_encaisses'] / $b['joues'], $a['joues']]])->take(5)->values(),
            'discipline' => $cartons->groupBy('equipe_id')->map(fn (Collection $groupe): array => ['equipe' => $groupe->first()->equipe, 'jaunes' => $jaunes($groupe), 'rouges' => $groupe->count() - $jaunes($groupe)])
                ->sortByDesc(fn (array $ligne): int => $ligne['rouges'] * 3 + $ligne['jaunes'])->take(5)->values(),
            'contre_son_camp' => $contreSonCamp->load(['equipe', 'rencontre.equipeDomicile', 'rencontre.equipeExterieur'])->sortByDesc('id')->values(),
        ];
    }
}
