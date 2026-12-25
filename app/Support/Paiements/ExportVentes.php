<?php

namespace App\Support\Paiements;

use App\Models\Ecriture;
use Illuminate\Database\Eloquent\Builder;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\XLSX\Writer;

/**
 * Registre des ventes en fichier Excel (cahier des charges : tableau de bord des recettes et exports).
 */
final class ExportVentes
{
    /**
     * @param  Builder<Ecriture>  $ecritures
     * @return string chemin d'un fichier temporaire
     */
    public static function xlsx(Builder $ecritures): string
    {
        $fichier = (string) tempnam(sys_get_temp_dir(), 'ventes');
        $ecrivain = new Writer;
        $ecrivain->openToFile($fichier);
        $ecrivain->addRow(Row::fromValues(['Date', 'Référence', 'Écriture', 'Vente', 'Payé par le client', 'Frais du prestataire', 'Commission', 'Pour vous', 'Paiement de test']));

        foreach ($ecritures->with('paiement')->lazyById(500) as $ecriture) {
            $ecrivain->addRow(Row::fromValues([$ecriture->created_at->format('d/m/Y H:i'), $ecriture->paiement->reference, Ecriture::TYPES[$ecriture->type], $ecriture->libelle,
                $ecriture->brut, $ecriture->frais, $ecriture->commission, $ecriture->net, $ecriture->est_test ? 'oui' : 'non']));
        }

        $ecrivain->close();

        return $fichier;
    }
}
