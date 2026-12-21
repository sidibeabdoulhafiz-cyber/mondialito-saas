<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Rappel du tirage au sort la veille (repris de Mondialito Sports).
Schedule::command('tirage:rappels')->hourly()->withoutOverlapping();
