<?php

use App\Http\Middleware\ResoudreOrganisationParSousDomaine;
use App\Support\OrganisationCourante;
use Illuminate\Support\Facades\Route;

/*
| Espace public de chaque organisation : {slug}.{domaine}.
| Ce groupe doit rester avant les routes du domaine principal.
*/
Route::domain('{organisation}.'.config('app.domaine'))
    ->middleware(ResoudreOrganisationParSousDomaine::class)
    ->group(function (): void {
        Route::get('/', fn (OrganisationCourante $organisationCourante) => view('organisation.accueil', [
            'organisation' => $organisationCourante->get(),
        ]))->name('organisation.accueil');
    });

Route::get('/', function () {
    return view('welcome');
});
