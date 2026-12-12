<?php

namespace Database\Factories;

use App\Enums\ChoixRepechage;
use App\Enums\FormatTournoi;
use App\Enums\StatutTournoi;
use App\Enums\SystemeCroisement;
use App\Models\Organisation;
use App\Models\Tournoi;
use App\Support\Tournois\Etapes;
use App\Support\Tournois\TableauPersonnalise;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Le tournoi est créé dans l'organisation courante : appelez-la dans OrganisationCourante::pour(),
 * ou passez une organisation avec pourOrganisation().
 *
 * @extends Factory<Tournoi>
 */
class TournoiFactory extends Factory
{
    /**
     * Par défaut : 16 équipes en 4 poules de 4, 2 qualifiés par poule, tableau de 8, prêt à ouvrir.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'nom' => 'Tournoi '.fake()->unique()->city(),
            'lieu' => fake()->city(),
            'date_debut' => now()->addMonth()->toDateString(),
            'date_fin' => now()->addMonths(2)->toDateString(),
            'format' => FormatTournoi::PoulesEtPhaseFinale,
            'max_equipes' => 16,
            'equipes_par_poule' => 4,
            'qualifies_par_poule' => 2,
            'systeme_croisement' => SystemeCroisement::Rotation,
            'choix_repechage' => null,
            'montant_inscription' => 0,
        ];
    }

    public function pourOrganisation(Organisation $organisation): static
    {
        return $this->state(fn (array $attributes) => ['organisation_id' => $organisation->id]);
    }

    public function eliminationDirecte(int $equipes = 8): static
    {
        return $this->state(fn (array $attributes) => [
            'format' => FormatTournoi::EliminationDirecte,
            'max_equipes' => $equipes,
            'equipes_par_poule' => null,
            'qualifies_par_poule' => null,
            'systeme_croisement' => null,
        ]);
    }

    /**
     * 20 équipes en 5 poules de 4, 1 qualifié par poule : 5 qualifiés, 3 places de repêchage.
     */
    public function avecRepechage(): static
    {
        return $this->state(fn (array $attributes) => [
            'max_equipes' => 20,
            'equipes_par_poule' => 4,
            'qualifies_par_poule' => 1,
            'choix_repechage' => ChoixRepechage::MeilleursSuivants,
        ]);
    }

    public function tourParTour(int $equipes = 24, string $regleImpair = 'exemption_tirage'): static
    {
        return $this->eliminationDirecte($equipes)->state(fn (array $attributes) => [
            'format' => FormatTournoi::TourParTour,
            'regle_impair' => $regleImpair,
        ]);
    }

    /**
     * Format Challenge de référence : 24 équipes, modèle Etapes::challenge24().
     */
    public function challenge(): static
    {
        return $this->eliminationDirecte(24)->state(fn (array $attributes) => [
            'format' => FormatTournoi::Challenge,
            'etapes' => Etapes::challenge24(),
        ]);
    }

    /**
     * Tableau final défini par l'organisation : 4 poules, quarts croisés, demi-finales QF1-QF3 et QF2-QF4.
     */
    public function tableauDefini(): static
    {
        return $this->state(fn (array $attributes) => [
            'systeme_croisement' => SystemeCroisement::Personnalise,
            'tableau_final' => TableauPersonnalise::MODELE_4_POULES,
        ]);
    }

    public function statut(StatutTournoi $statut): static
    {
        return $this->state(fn (array $attributes) => ['statut' => $statut]);
    }
}
