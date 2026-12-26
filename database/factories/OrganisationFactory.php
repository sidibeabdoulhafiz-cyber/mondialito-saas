<?php

namespace Database\Factories;

use App\Enums\RoleOrganisation;
use App\Enums\StatutOrganisation;
use App\Models\Organisation;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Organisation>
 */
class OrganisationFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $nom = 'Tournoi '.fake()->unique()->city();

        return [
            'nom' => $nom,
            'slug' => Str::slug($nom).'-'.fake()->unique()->numberBetween(1, 99999),
            'statut' => StatutOrganisation::Active,
            'email' => fake()->safeEmail(),
            'telephone' => fake()->numerify('+225 07 ## ## ## ##'),
        ];
    }

    public function enAttente(): static
    {
        return $this->state(fn (array $attributes) => ['statut' => StatutOrganisation::EnAttente]);
    }

    public function suspendue(): static
    {
        return $this->state(fn (array $attributes) => ['statut' => StatutOrganisation::Suspendue]);
    }

    /**
     * Ajoute un membre avec le rôle donné (propriétaire par défaut).
     */
    public function avecMembre(User $user, RoleOrganisation $role = RoleOrganisation::Proprietaire): static
    {
        return $this->afterCreating(fn (Organisation $organisation) => $organisation->ajouterMembre($user, $role));
    }
}
