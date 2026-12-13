<?php

namespace Database\Factories;

use App\Models\Poule;
use App\Models\Tournoi;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * La poule est créée dans l'organisation de son tournoi : appelez-la dans OrganisationCourante::pour().
 *
 * @extends Factory<Poule>
 */
class PouleFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $ordre = fake()->unique()->numberBetween(1, 16);

        return [
            'tournoi_id' => Tournoi::factory(),
            'nom' => 'Poule '.chr(64 + $ordre),
            'ordre' => $ordre,
        ];
    }
}
