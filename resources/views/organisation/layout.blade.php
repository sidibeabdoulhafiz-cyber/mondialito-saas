{{-- Gabarit provisoire de l'espace public : le design arrivera avec la charte graphique. --}}
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    @stack('meta')
    @if ($favicon = \App\Support\Marque::favicon())<link rel="icon" href="{{ $favicon }}">@endif
    {{-- Couleur de l'organisation (tirée de son logo), sinon celle du SaaS : à utiliser par le futur design. --}}
    <style>:root { --couleur-principale: {{ \App\Support\Marque::couleur($organisation) }}; }</style>
    @stack('scripts')
    <title>@yield('titre') · {{ $organisation->nom }}</title>
</head>
<body>
    <header>
        <a href="/">
            @if ($logo = \App\Support\Marque::logoDe($organisation))
                <img src="{{ $logo }}" alt="{{ $organisation->nom }}" height="48">
            @else
                {{ $organisation->nom }}
            @endif
        </a>
        <nav aria-label="Menu">
            <a href="/">Tournois</a> · <a href="/actualites">Actualités</a>
        </nav>
    </header>
    <main>
        @yield('contenu')
    </main>
    <footer>
        <nav aria-label="Pages légales">
            <a href="/contact">Contact</a> ·
            <a href="/confidentialite">Confidentialité</a> ·
            <a href="/conditions-utilisation">Conditions d’utilisation</a> ·
            <a href="/cookies">Cookies</a>
        </nav>
        @if ($organisation->afficheLaMentionPlateforme())
            <p><small>Propulsé par {{ \App\Support\Marque::nom() }}</small></p>
        @endif
    </footer>
</body>
</html>
