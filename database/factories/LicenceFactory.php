<?php

namespace Database\Factories;

use App\Enums\StatutLicence;
use App\Models\Joueur;
use App\Models\Licence;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Licence>
 */
class LicenceFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'joueur_id' => Joueur::factory(),
            'equipe_id' => fn (array $attributs): int => Joueur::query()->findOrFail($attributs['joueur_id'])->equipe_id,
            'tournoi_id' => fn (array $attributs): int => Joueur::query()->findOrFail($attributs['joueur_id'])->equipe->tournoi_id,
            'est_gratuit' => true,
            'statut' => StatutLicence::Active,
            'numero_licence' => fn (): string => Licence::nouveauNumero(),
        ];
    }
}
