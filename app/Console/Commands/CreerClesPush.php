<?php

namespace App\Console\Commands;

use App\Support\OpensslWindows;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Minishlink\WebPush\VAPID;
use Throwable;

/**
 * Crée les clés VAPID des alertes et les écrit dans le .env, une seule fois (repris de Mondialito Sports). Les
 * changer rendrait tous les abonnements inutilisables.
 */
#[Signature('push:cles {--afficher : Affiche les clés au lieu de les écrire dans le .env}')]
#[Description('Crée les clés VAPID des alertes Web Push (une seule fois)')]
class CreerClesPush extends Command
{
    public function handle(): int
    {
        if (filled(config('services.webpush.cle_publique')) && filled(config('services.webpush.cle_privee'))) {
            $this->info('Les clés des alertes existent déjà : rien à faire.');

            return self::SUCCESS;
        }

        OpensslWindows::configurer();

        try {
            $cles = VAPID::createVapidKeys();
        } catch (Throwable $erreur) {
            $this->error('OpenSSL n’a pas pu créer les clés : '.$erreur->getMessage());

            return self::FAILURE;
        }

        if ($this->option('afficher')) {
            $this->line('VAPID_PUBLIC_KEY='.$cles['publicKey']);
            $this->line('VAPID_PRIVATE_KEY='.$cles['privateKey']);

            return self::SUCCESS;
        }

        $chemin = $this->laravel->environmentFilePath();

        if (! is_file($chemin) || ! is_writable($chemin)) {
            $this->error('Fichier .env introuvable ou protégé. Relancez avec --afficher et copiez les deux lignes dans le .env.');

            return self::FAILURE;
        }

        $contenu = (string) file_get_contents($chemin);

        foreach (['VAPID_PUBLIC_KEY' => $cles['publicKey'], 'VAPID_PRIVATE_KEY' => $cles['privateKey']] as $cle => $valeur) {
            $ligne = $cle.'='.$valeur;
            $contenu = preg_match("/^{$cle}=.*$/m", $contenu) ? (string) preg_replace("/^{$cle}=.*$/m", $ligne, $contenu) : rtrim($contenu)."\n".$ligne."\n";
        }

        file_put_contents($chemin, $contenu);
        $this->call('config:clear');
        $this->info('Clés des alertes créées et enregistrées dans le .env. Ne les changez plus.');

        return self::SUCCESS;
    }
}
