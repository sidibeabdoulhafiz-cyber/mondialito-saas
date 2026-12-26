<?php

namespace App\Support\Sms;

use App\Models\Reglage;
use App\Models\SmsJournal;
use Illuminate\Support\Str;
use Throwable;

/**
 * SMS transactionnels (cahier des charges) : en plus de l'e-mail, jamais à sa place. Un SMS qui ne part pas ne bloque
 * rien. Chaque type et le plafond par organisation se règlent dans la console.
 */
final class Sms
{
    /**
     * À appeler avec l'organisation courante définie.
     */
    public static function envoyer(string $objet, ?string $numero, string $texte): bool
    {
        $transport = app(EnvoiSms::class);
        $reglage = Reglage::lire('sms');
        $numero = self::normaliser($numero);

        if ($numero === null || ! ($reglage[$objet] ?? false) || ! $transport->estConfigure()) {
            return false;
        }

        // Sans accent : un accent hors de l'alphabet SMS triple le prix du message.
        $texte = Str::squish(Str::ascii($texte));
        $parties = strlen($texte) <= 160 ? 1 : (int) ceil(strlen($texte) / 153);
        $ligne = ['objet' => $objet, 'destinataire' => self::masquer($numero), 'parties' => $parties, 'est_test' => $transport->estTest()];

        try {
            $utilises = (int) SmsJournal::query()->where('statut', 'envoye')->where('created_at', '>=', now()->startOfMonth())->sum('parties');

            if ($utilises + $parties > (int) $reglage['maximum']) {
                SmsJournal::query()->create([...$ligne, 'statut' => 'plafond']);

                return false;
            }

            $transport->envoyer($numero, $texte);
            SmsJournal::query()->create([...$ligne, 'statut' => 'envoye']);

            return true;
        } catch (Throwable $erreur) {
            report($erreur);
            rescue(fn () => SmsJournal::query()->create([...$ligne, 'statut' => 'echec', 'erreur' => class_basename($erreur)]), report: false);

            return false;
        }
    }

    /**
     * Numéro international, ou null s'il n'est pas utilisable.
     */
    public static function normaliser(?string $numero): ?string
    {
        $numero = (string) preg_replace('/[^\d+]/', '', (string) $numero);
        $numero = str_starts_with($numero, '00') ? '+'.substr($numero, 2) : $numero;
        $indicatif = (string) config('sms.indicatif');

        return match (true) {
            preg_match('/^\+[1-9]\d{7,14}$/', $numero) === 1 => $numero,
            preg_match('/^0\d{9}$/', $numero) === 1 => '+'.$indicatif.$numero,
            preg_match('/^'.preg_quote($indicatif, '/').'\d{10}$/', $numero) === 1 => '+'.$numero,
            default => null,
        };
    }

    public static function masquer(string $numero): string
    {
        return Str::mask($numero, '•', 4, max(0, mb_strlen($numero) - 6));
    }
}
