<?php

namespace Database\Factories;

use App\Models\Equipe;
use App\Models\Rencontre;
use App\Models\Tournoi;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Le match est créé dans l'organisation de son tournoi : appelez-la dans OrganisationCourante::pour().
 *
 * @extends Factory<Rencontre>
 */
class RencontreFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'tournoi_id' => Tournoi::factory(),
            'numero' => 'M'.fake()->unique()->numberBetween(100, 999),
            'equipe_domicile_id' => Equipe::factory(),
            'equipe_exterieur_id' => Equipe::factory(),
        ];
    }
}
