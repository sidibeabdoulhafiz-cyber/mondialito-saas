<?php

namespace App\Support\Paiements;

use App\Models\User;
use Illuminate\Support\Str;

/**
 * Celui qui achète : un compte, ou une personne qui donne seulement son nom, son e-mail et son téléphone.
 */
final readonly class Acheteur
{
    private function __construct(public ?User $compte, public string $nom, public string $email, public ?string $telephone) {}

    public static function de(User|self $client): self
    {
        return $client instanceof self ? $client : new self($client, $client->name, $client->email, null);
    }

    public static function sansCompte(string $nom, string $email, ?string $telephone = null): self
    {
        return new self(null, Str::squish($nom), Str::lower(trim($email)), filled($telephone) ? Str::limit(trim((string) $telephone), 30, '') : null);
    }

    /**
     * Colonnes à enregistrer avec l'achat.
     *
     * @return array<string, mixed>
     */
    public function colonnes(): array
    {
        return $this->compte ? ['user_id' => $this->compte->id]
            : ['user_id' => null, 'client_nom' => $this->nom, 'client_email' => $this->email, 'client_telephone' => $this->telephone, 'cle' => Str::random(40)];
    }

    /**
     * Condition pour retrouver ses autres achats.
     *
     * @return array<string, mixed>
     */
    public function condition(): array
    {
        return $this->compte ? ['user_id' => $this->compte->id] : ['user_id' => null, 'client_email' => $this->email];
    }
}
