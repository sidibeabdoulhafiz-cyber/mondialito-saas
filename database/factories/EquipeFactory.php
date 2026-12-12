<?php

namespace Database\Factories;

use App\Enums\StatutEquipe;
use App\Models\Equipe;
use App\Models\Tournoi;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * L'équipe est créée dans l'organisation de son tournoi : appelez-la dans OrganisationCourante::pour().
 *
 * @extends Factory<Equipe>
 */
class EquipeFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'tournoi_id' => Tournoi::factory(),
            'president_id' => User::factory(),
            'nom' => 'Lions de '.fake()->unique()->city(),
            'ville' => fake()->city(),
            'telephone' => '07 '.fake()->numerify('## ## ## ##'),
            'statut' => StatutEquipe::EnAttente,
        ];
    }

    public function inscrite(): static
    {
        return $this->state(fn (array $attributes) => ['statut' => StatutEquipe::Inscrite, 'decision_at' => now()]);
    }
}
