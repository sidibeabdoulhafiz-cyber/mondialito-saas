<?php

namespace Database\Factories;

use App\Enums\TypeBut;
use App\Models\But;
use App\Models\Joueur;
use App\Models\Rencontre;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * À créer dans l'organisation du match ; l'équipe est celle du joueur. Pour une saisie réelle, passez par FeuilleDeMatch.
 *
 * @extends Factory<But>
 */
class ButFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'rencontre_id' => Rencontre::factory(),
            'joueur_id' => Joueur::factory(),
            'equipe_id' => fn (array $attributs): int => Joueur::query()->findOrFail($attributs['joueur_id'])->equipe_id,
            'type' => TypeBut::Normal,
            'minute' => fake()->numberBetween(1, 90),
            'uuid' => (string) Str::uuid(),
        ];
    }
}
