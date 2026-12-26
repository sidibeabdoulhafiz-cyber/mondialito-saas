<?php

namespace App\Models;

use App\Models\Concerns\AppartientAOrganisation;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * Journal des SMS : pour quoi, combien, envoyé ou échec. Ni le texte ni le numéro complet ne sont gardés.
 */
#[Fillable(['objet', 'destinataire', 'parties', 'statut', 'est_test', 'erreur'])]
class SmsJournal extends Model
{
    use AppartientAOrganisation;

    public const OBJETS = ['achat' => 'Achat à payer', 'billets' => 'Billets prêts', 'paiement' => 'Paiement confirmé', 'recu' => 'Reçu refusé'];

    public const STATUTS = ['envoye' => 'Envoyé', 'echec' => 'Échec', 'plafond' => 'Plafond du mois atteint'];

    protected $table = 'sms_journal';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['est_test' => 'boolean', 'parties' => 'integer'];
    }
}
