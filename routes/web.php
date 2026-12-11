<?php

use App\Http\Controllers\EspacePublicController;
use App\Http\Middleware\ResoudreOrganisationParSousDomaine;
use Illuminate\Support\Facades\Route;

/*
| Espace public de chaque organisation : {slug}.{domaine}.
| Ce groupe doit rester avant les routes du domaine principal.
*/
Route::domain('{organisation}.'.config('app.domaine'))
    ->middleware(ResoudreOrganisationParSousDomaine::class)
    ->name('organisation.')
    ->group(function (): void {
        Route::get('/', [EspacePublicController::class, 'accueil'])->name('accueil');
        Route::get('/tournois/{tournoi:slug}', [EspacePublicController::class, 'tournoi'])->name('tournoi');
        Route::get('/tournois/{tournoi:slug}/comment-se-joue', [EspacePublicController::class, 'commentSeJoue'])->name('tournoi.comment-se-joue');
    });

Route::get('/', function () {
    return view('welcome');
});
