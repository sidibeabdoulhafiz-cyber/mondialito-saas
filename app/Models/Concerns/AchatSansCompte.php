<?php

namespace App\Models\Concerns;

/**
 * Achat fait avec ou sans compte. Sans compte, l'acheteur le retrouve par un lien secret reçu par e-mail.
 */
trait AchatSansCompte
{
    public function nomDuClient(): string
    {
        return (string) ($this->user?->name ?? $this->client_nom ?? 'Client');
    }

    public function emailDuClient(): ?string
    {
        return $this->user?->email ?? $this->client_email;
    }

    /**
     * Page de l'achat pour celui qui n'a pas de compte, sinon null.
     */
    public function lienSansCompte(string $route = 'organisation.achat'): ?string
    {
        if ($this->user_id !== null || blank($this->cle)) {
            return null;
        }

        return route($route, ['organisation' => $this->organisation->slug, 'cle' => $this->cle]);
    }
}
