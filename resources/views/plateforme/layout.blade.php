{{-- Habillage des pages publiques de la plateforme (domaine principal). --}}
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('titre') · {{ \App\Support\Marque::nom() }}</title>
    <meta name="description" content="@yield('description')">
    <link rel="canonical" href="{{ $canonique ?? url()->current() }}">
    <meta property="og:site_name" content="{{ \App\Support\Marque::nom() }}">
    <meta property="og:type" content="website">
    <meta property="og:locale" content="fr_CI">
    <meta property="og:url" content="{{ $canonique ?? url()->current() }}">
    <meta property="og:title" content="@yield('titre')">
    <meta property="og:description" content="@yield('description')">
    @if ($logo = \App\Support\Marque::logo())<meta property="og:image" content="{{ $logo }}">@endif
    <meta name="twitter:card" content="summary">
    @if ($google = \App\Models\Reglage::lire('referencement')['google'])<meta name="google-site-verification" content="{{ $google }}">@endif
    @stack('meta')
    @if ($favicon = \App\Support\Marque::favicon())<link rel="icon" href="{{ $favicon }}">@endif
    @include('organisation.partials.base')
    @include('partials.navigation-rapide')
</head>
<body>
    <a class="evitement" href="#contenu">Aller au contenu</a>
    <header class="haut">
        <div class="cadre">
            <a class="logo" href="/">@if ($logo)<img src="{{ $logo }}" alt="{{ \App\Support\Marque::nom() }}" height="44">@else{{ \App\Support\Marque::nom() }}@endif</a>
            <nav class="menu" aria-label="Menu">
                <a href="/" @if (request()->is('/')) aria-current="page" @endif>Tournois</a>
                <a href="/organiser-un-tournoi" @if (request()->is('organiser-un-tournoi*')) aria-current="page" @endif>Organiser un tournoi</a>
            </nav>
            <a class="bouton" href="/organisateur">Organisateur</a>
            <a class="compte" href="/espace" aria-label="Espace équipe">@include('organisation.partials.icone', ['nom' => 'Compte'])</a>
        </div>
    </header>
    <main id="contenu" tabindex="-1">
        @yield('contenu')
    </main>
    <footer class="pied"><div class="cadre">
        <div><h2>{{ \App\Support\Marque::nom() }}</h2></div>
        <nav aria-label="Organiser un tournoi">
            <h2>Organiser un tournoi</h2>
            <ul>
                @foreach (\App\Support\PagesOrganisateur::toutes() as $adresse => $lien)<li><a href="/organiser-un-tournoi/{{ $adresse }}">{{ $lien['titre'] }}</a></li>@endforeach
            </ul>
        </nav>
        <nav aria-label="Espaces">
            <h2>Espaces</h2>
            <ul>
                <li><a href="/organisateur">Espace organisateur</a></li>
                <li><a href="/espace">Espace équipe</a></li>
                @if (\App\Models\OffrePartenaire::query()->enCours()->where('sur_le_site', true)->exists())<li><a href="/partenaires">Nos partenaires</a></li>@endif
            </ul>
        </nav>
    </div></footer>
</body>
</html>
