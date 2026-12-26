<?php

namespace App\Models;

use App\Models\Concerns\AppartientAOrganisation;
use App\Support\Paiements\LienWave;
use App\Support\Paiements\PasserellePortefeuille;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Model;

/**
 * Compte où une organisation encaisse ses ventes : SasPay (paiement en ligne confirmé tout seul) ou son lien Wave
 * (le client envoie son reçu). Les clés sont chiffrées en base et ne sont jamais réaffichées.
 */
#[Hidden(['saspay_cle', 'saspay_secret'])]
class CompteEncaissement extends Model
{
    use AppartientAOrganisation;

    public const MOYENS = ['saspay' => 'SasPay', 'wave' => 'Lien Wave et reçu', 'portefeuille' => 'Portefeuille'];

    protected $table = 'comptes_encaissement';

    protected $guarded = ['*'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['saspay_cle' => 'encrypted', 'saspay_secret' => 'encrypted', 'teste_at' => 'datetime', 'notification_at' => 'datetime'];
    }

    /**
     * Le moyen choisi est-il réglé au complet ?
     */
    public function estPret(): bool
    {
        return match ($this->moyen) {
            'saspay' => filled($this->saspay_cle),
            'wave' => LienWave::estAccepte((string) $this->wave_lien),
            'portefeuille' => PasserellePortefeuille::estAutorisee(),
            default => false,
        };
    }

    /**
     * Clé d'essai de SasPay : aucun argent réel ne circule.
     */
    public function cleEstDeTest(): bool
    {
        return str_starts_with((string) $this->saspay_cle, 'sk_test_');
    }
}
