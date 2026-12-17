<?php

namespace App\Models;

use App\Models\Concerns\AppartientAOrganisation;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Throwable;

/**
 * Journal des e-mails envoyés par l'organisation (repris de Mondialito Sports) : à qui, quel sujet, quel modèle,
 * envoyé ou échec (avec le message d'erreur). Le contenu des e-mails n'est pas conservé.
 */
#[Fillable(['destinataire', 'sujet', 'modele', 'statut', 'erreur'])]
class EmailJournal extends Model
{
    use AppartientAOrganisation;

    protected $table = 'emails_journal';

    /**
     * Le code à 6 chiffres d'un sujet (« 123456 : votre code… ») n'est jamais gardé.
     */
    public static function masquer(?string $sujet): ?string
    {
        return $sujet === null ? null : mb_substr((string) preg_replace('/\b\d{6}\b/', '••••••', $sujet), 0, 255);
    }

    public static function envoye(string $destinataire, ?string $sujet, ?string $modele): void
    {
        rescue(fn () => static::query()->create(['destinataire' => mb_substr($destinataire, 0, 190), 'sujet' => static::masquer($sujet),
            'modele' => $modele, 'statut' => 'envoye']), report: false);
    }

    /**
     * Enregistre un échec d'envoi, sans jamais écrire de mot de passe ou de clé dans le journal.
     */
    public static function echec(string $destinataire, ?string $sujet, ?string $modele, Throwable $erreur): void
    {
        $message = preg_replace('/(api[-_ ]?key|password|secret|token)\S*\s*[:=]\s*\S+/i', '$1: ***', $erreur->getMessage());

        rescue(fn () => static::query()->create(['destinataire' => mb_substr($destinataire, 0, 190), 'sujet' => static::masquer($sujet),
            'modele' => $modele, 'statut' => 'echec', 'erreur' => mb_substr((string) $message, 0, 2000)]), report: false);
    }
}
