<?php

namespace App\Support\Affiches;

use App\Enums\StatutRencontre;
use App\Enums\TypeAffiche;
use App\Models\Affiche;
use App\Models\Equipe;
use App\Models\Joueur;
use App\Models\ModeleAffiche;
use App\Models\Organisation;
use App\Models\Partenaire;
use App\Models\Poule;
use App\Models\Rencontre;
use App\Models\Tournoi;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Équipes, matchs et scores inventés, jamais enregistrés : ils montrent un modèle avant que l'organisateur ait des matchs.
 */
final class Exemple
{
    private const EQUIPES = ['Étoile du Nord', 'AS Savane', 'Lions du Sud', 'FC Harmattan', 'Racing Lagune', 'Union Baobab', 'Jeunes du Port', 'Espoir FC'];

    /** Scores des matchs joués, dans l'ordre. */
    private const SCORES = [[2, 1], [0, 3], [1, 0], [2, 2], [4, 1], [0, 2]];

    public readonly Affiche $affiche;

    /** @var Collection<int, Equipe> */
    private Collection $equipes;

    private Carbon $jour;

    public function __construct(TypeAffiche $type, Organisation $organisation, ModeleAffiche $modele)
    {
        $this->jour = now()->addMonth()->startOfMonth()->next('saturday')->setTime(16, 0);
        $this->equipes = collect(self::EQUIPES)->map(fn (string $nom, int $i): Equipe => (new Equipe)->forceFill(['id' => $i + 1, 'nom' => $nom]));
        $tournoi = (new Tournoi)->forceFill(['nom' => 'Coupe de votre ville', 'lieu' => 'Stade municipal', 'date_debut' => $this->jour->copy(), 'date_fin' => $this->jour->copy()->addDays(15)]);
        $tournoi->setRelation('champion', $type === TypeAffiche::Champion ? $this->equipes[0] : null);
        $this->affiche = (new Affiche)->forceFill(['type' => $type, 'cadrage' => 'centre', 'photos' => []]);
        $this->affiche->exemple = $this;
        $this->affiche->setRelation('organisation', $organisation)->setRelation('modele', $modele)->setRelation('tournoi', $tournoi)->setRelation('poule', null)
            ->setRelation('rencontre', $type->demandeUnMatch() ? $this->rencontre(0, 1, joue: $type->demandeUnScore()) : null)
            ->setRelation('joueur', $type === TypeAffiche::HommeDuMatch ? (new Joueur)->forceFill(['prenom' => 'Prénom', 'nom' => 'Nom', 'numero' => 10])->setRelation('equipe', $this->equipes[0]) : null)->setRelation('equipe', null);
    }

    /**
     * @return Collection<int, Partenaire>
     */
    public function partenaires(): Collection
    {
        return collect($this->affiche->type->montreLesPartenaires() ? ['Mairie', 'Radio locale', 'Pharmacie du Marché', 'Boulangerie Espoir', 'Imprimerie Centrale', 'Hôtel du Stade'] : [])
            ->map(fn (string $nom): Partenaire => (new Partenaire)->forceFill(['nom' => $nom]));
    }

    /**
     * @return Collection<int, Rencontre>
     */
    public function programme(): Collection
    {
        return collect([0, 1, 2, 3])->map(fn (int $i): Rencontre => $this->rencontre(2 * $i, 2 * $i + 1, rang: $i));
    }

    /**
     * @return array{nom: string, matchs: Collection<int, Rencontre>}
     */
    public function tour(): array
    {
        return ['nom' => 'Quarts de finale', 'matchs' => collect([0, 1, 2, 4])->values()->map(fn (int $score, int $i): Rencontre => $this->rencontre(2 * $i, 2 * $i + 1, joue: true, rang: $score, phase: Rencontre::PHASE_TABLEAU))];
    }

    /**
     * @return Collection<int, Poule>
     */
    public function poules(): Collection
    {
        // Un classement se lit mieux avec une seule poule.
        $noms = $this->affiche->type === TypeAffiche::Classement ? ['Poule A'] : ['Poule A', 'Poule B'];

        return collect($noms)->map(fn (string $nom, int $i): Poule => (new Poule)->forceFill(['nom' => $nom])->setRelation('equipes', $this->equipes->slice($i * 4, 4)->values()));
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function classement(Poule $poule): array
    {
        $chiffres = [[3, 2, 1, 0, 5, 7], [3, 2, 0, 1, 2, 6], [3, 1, 1, 1, -1, 4], [3, 0, 0, 3, -6, 0]];

        return $poule->equipes->values()->map(fn (Equipe $equipe, int $i): array => ['rang' => $i + 1, 'equipe' => $equipe,
            ...array_combine(['joues', 'victoires', 'nuls', 'defaites', 'difference_buts', 'points'], $chiffres[$i])])->all();
    }

    /**
     * @return list<list<?Rencontre>>
     */
    public function tableau(): array
    {
        $quarts = $this->tour()['matchs']->all();
        $vainqueurs = array_map(fn (Rencontre $match): int => $match->vainqueurId() - 1, $quarts);

        return [$quarts, [$this->rencontre($vainqueurs[0], $vainqueurs[1]), $this->rencontre($vainqueurs[2], $vainqueurs[3])], [null]];
    }

    private function rencontre(int $domicile, int $exterieur, bool $joue = false, int $rang = 0, string $phase = Rencontre::PHASE_GROUPES): Rencontre
    {
        $score = $joue ? self::SCORES[$rang] : [null, null];
        $rencontre = (new Rencontre)->forceFill(['phase' => $phase, 'numero' => 'QF1', 'est_petite_finale' => false, 'date_heure' => $this->jour->copy()->addHours($rang), 'terrain' => 'Stade municipal',
            'equipe_domicile_id' => $this->equipes[$domicile]->id, 'equipe_exterieur_id' => $this->equipes[$exterieur]->id,
            'score_domicile' => $score[0], 'score_exterieur' => $score[1], 'statut' => $joue ? StatutRencontre::Termine : StatutRencontre::Planifie]);

        return $rencontre->setRelation('equipeDomicile', $this->equipes[$domicile])->setRelation('equipeExterieur', $this->equipes[$exterieur])
            ->setRelation('poule', $phase === Rencontre::PHASE_GROUPES ? (new Poule)->forceFill(['nom' => 'Poule A']) : null);
    }
}
