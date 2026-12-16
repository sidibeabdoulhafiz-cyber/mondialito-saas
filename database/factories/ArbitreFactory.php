<?php

namespace Database\Factories;

use App\Models\Arbitre;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * L'arbitre est créé dans l'organisation courante : appelez-la dans OrganisationCourante::pour().
 *
 * @extends Factory<Arbitre>
 */
class ArbitreFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'prenom' => fake()->firstName(),
            'nom' => fake()->unique()->lastName(),
            'telephone' => '07 '.fake()->numerify('## ## ## ##'),
            'est_actif' => true,
        ];
    }
}
