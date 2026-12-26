<?php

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
