<?php

namespace App\Support;

/**
 * Sous Windows (WAMP, Laragon…), OpenSSL ne sait pas créer de clé sans son fichier openssl.cnf (repris de
 * Mondialito Sports) : on lui indique celui fourni avec PHP. Sans effet sous Linux.
 */
final class OpensslWindows
{
    public static function configurer(): void
    {
        if (PHP_OS_FAMILY !== 'Windows' || getenv('OPENSSL_CONF')) {
            return;
        }

        $dossierPhp = dirname(PHP_BINARY);
        $candidats = [
            $dossierPhp.'/extras/ssl/openssl.cnf',
            $dossierPhp.'/../extras/ssl/openssl.cnf',
            ...glob(dirname($dossierPhp, 2).'/apache/*/conf/openssl.cnf') ?: [],
            'C:/Program Files/Common Files/SSL/openssl.cnf',
        ];

        foreach ($candidats as $fichier) {
            if (is_file($fichier)) {
                putenv('OPENSSL_CONF='.$fichier);
                $_SERVER['OPENSSL_CONF'] = $fichier;

                return;
            }
        }
    }
}
