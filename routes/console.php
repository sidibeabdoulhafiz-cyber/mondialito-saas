<?php

use App\Support\Exploitation\Demo;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Rappel du tirage au sort la veille (repris de Mondialito Sports).
Schedule::command('tirage:rappels')->hourly()->withoutOverlapping();

// Paiements SasPay en attente : contrôle régulier, au cas où une notification se perd (repris de Mondialito Sports).
Schedule::command('paiements:verifier')->everyFiveMinutes()->withoutOverlapping();

// Factures du mois écoulé, relances et suspensions (sans effet tant que FACTURATION_ACTIVE est éteint).
Schedule::command('facturation:suivre')->dailyAt('07:00')->withoutOverlapping();

// Sauvegarde de la base chaque nuit, relue et gardée 30 jours.
Schedule::command('sauvegarde:faire')->dailyAt('03:17')->withoutOverlapping();

// Photos, logos et reçus : une archive chaque dimanche, gardée quatre semaines (repris de Mondialito Sports).
Schedule::command('sauvegarde:fichiers')->weeklyOn(0, '03:47')->withoutOverlapping();

// Essai de restauration chaque mois (cahier des charges).
Schedule::command('sauvegarde:essayer')->monthlyOn(2, '04:10')->withoutOverlapping();

// État du site : contrôlé chaque minute, une alerte au changement seulement.
Schedule::command('surveillance:suivre')->everyMinute()->withoutOverlapping(5);

// Site de démonstration remis à zéro chaque nuit : seulement là où il est déclaré comme tel.
Schedule::command('demo:remettre')->dailyAt('04:00')->withoutOverlapping()->when(fn (): bool => Demo::estActive());
