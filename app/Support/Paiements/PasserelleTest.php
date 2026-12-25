<?php

namespace App\Support\Paiements;

use App\Filament\Equipe\Pages\PagePaiement;
use App\Models\Paiement;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * Paiement de test : aucun argent ne circule. Le client choisit lui-même, sur la page de paiement, si le paiement
 * réussit ou échoue. Remplacée par le vrai prestataire en production.
 */
class PasserelleTest implements PasserellePaiement
{
    /**
     * Jamais en production, même si PAIEMENT_TEST y est laissé à « true ».
     */
    public static function estAutorisee(): bool
    {
        return config('paiements.test') && ! app()->isProduction();
    }

    public function nom(): string
    {
        return 'test';
    }

    public function estTest(): bool
    {
        return true;
    }

    public function ouvrir(Paiement $paiement): array
    {
        return ['session' => 'test_'.Str::lower(Str::random(24)), 'url' => PagePaiement::urlDe($paiement)];
    }

    public function etat(Paiement $paiement): array
    {
        return match (Cache::get($this->cle($paiement))) {
            'reussi' => ['statut' => 'paye', 'transaction' => $paiement->session_id, 'frais' => 0],
            'echoue' => ['statut' => 'echoue'],
            default => ['statut' => 'en_attente'],
        };
    }

    public function simuler(Paiement $paiement, bool $reussi): void
    {
        abort_unless(self::estAutorisee() && $paiement->passerelle === $this->nom() && $paiement->session_id !== null, 403);

        Cache::put($this->cle($paiement), $reussi ? 'reussi' : 'echoue', now()->addDay());
    }

    private function cle(Paiement $paiement): string
    {
        return 'paiement-test:'.$paiement->session_id;
    }
}
