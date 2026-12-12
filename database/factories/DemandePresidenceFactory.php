<?php

namespace Database\Factories;

use App\Enums\StatutDemandePresidence;
use App\Models\DemandePresidence;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * La demande est créée dans l'organisation courante : appelez-la dans OrganisationCourante::pour().
 *
 * @extends Factory<DemandePresidence>
 */
class DemandePresidenceFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'telephone' => '07 '.fake()->numerify('## ## ## ##'),
            'equipe' => 'Étoiles de '.fake()->city(),
            'message' => null,
            'statut' => StatutDemandePresidence::EnAttente,
        ];
    }
}
