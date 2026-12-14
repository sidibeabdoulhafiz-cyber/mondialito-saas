<?php

namespace Database\Factories;

use App\Enums\PosteJoueur;
use App\Models\Equipe;
use App\Models\Joueur;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Le joueur est créé dans l'organisation de son équipe : appelez-la dans OrganisationCourante::pour().
 *
 * @extends Factory<Joueur>
 */
class JoueurFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'equipe_id' => Equipe::factory(),
            'prenom' => fake()->firstNameMale(),
            'nom' => fake()->unique()->lastName(),
            'poste' => fake()->randomElement(PosteJoueur::cases()),
            'numero' => null,
            'date_naissance' => fake()->dateTimeBetween('-35 years', '-16 years')->format('Y-m-d'),
            'est_actif' => true,
        ];
    }
}
