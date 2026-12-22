<?php

namespace App\Http\Controllers;

use App\Support\Organisations\Parrainage;
use Filament\Facades\Filament;
use Illuminate\Http\RedirectResponse;

/**
 * Lien de parrainage : garde le code du parrain, puis ouvre la création de compte.
 */
class ParrainageController extends Controller
{
    public function __invoke(string $code): RedirectResponse
    {
        $panneau = Filament::getPanel('organisateur');
        $reponse = redirect()->to(auth()->check() ? $panneau->getUrl() : $panneau->getRegistrationUrl());

        return Parrainage::parrain($code) ? $reponse->withCookie(cookie(Parrainage::COOKIE, $code, 60 * 24 * 30)) : $reponse;
    }
}
