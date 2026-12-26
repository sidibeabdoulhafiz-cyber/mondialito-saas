{{-- Gabarit provisoire de l'espace public : le design arrivera avec la charte graphique. --}}
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    @hasSection('description')<meta name="description" content="@yield('description')">@endif

    <link rel="canonical" href="{{ url()->current() }}">
    @stack('meta')
    @php($alertes = \App\Support\Push\AlertesPush::disponibles($organisation))
    @if ($alertes)
        <meta name="csrf-token" content="{{ csrf_token() }}">
        <meta name="alertes-cle" content="{{ config('services.webpush.cle_publique') }}">
        @vite('resources/js/alertes.js')
    @endif
    @if ($favicon = \App\Support\Marque::favicon())<link rel="icon" href="{{ $favicon }}">@endif
    {{-- Couleur de l'organisation (tirée de son logo), sinon celle du SaaS : à utiliser par le futur design. --}}
    @include('organisation.partials.base')
    <style>:root { --couleur-principale: {{ \App\Support\Marque::couleur($organisation) }}; }</style>
    @stack('scripts')
    <title>@yield('titre') · {{ $organisation->nom }}</title>
</head>
<body>
    @includeWhen(\App\Support\Exploitation\Demo::estActive(), 'organisation.partials.demo')
    <a class="evitement" href="#contenu">Aller au contenu</a>
    @php($fete = request()->routeIs('organisation.accueil') ? \App\Support\Fetes::enCours($organisation) : null)
    <header>
        <a href="/">
            @if ($logo = \App\Support\Marque::logoDe($organisation))
                <img src="{{ $logo }}" alt="{{ $organisation->nom }}" height="48">
            @else
                {{ $organisation->nom }}
            @endif
        </a>
        <nav aria-label="Menu">
            <a href="/">Tournois</a> · <a href="/actualites">Actualités</a>@if ($organisation->aLaFonction(\App\Enums\Fonction::Palmares)) · <a href="/historique">Historique</a> · <a href="/palmares">Palmarès</a> · <a href="/statistiques">Statistiques</a>@endif
        </nav>
    </header>
    @if ($fete)
        @include('organisation.partials.fetes.haut')
    @endif
    <main id="contenu" tabindex="-1">
        @yield('contenu')
    </main>
    @if ($fete === 'noel')
        @include('organisation.partials.fetes.scene')
    @endif
    <footer>
        @if ($alertes)
            <section data-alertes aria-label="Alertes">
                <form>
                    <strong>Recevoir les alertes sur ce téléphone</strong>
                    @foreach (\App\Models\AbonnementPush::THEMES as $valeur => $libelle)
                        <label><input type="checkbox" name="themes" value="{{ $valeur }}" @checked($valeur !== 'annonces')> {{ $libelle }}</label>
                    @endforeach
                    <button type="submit">Activer</button>
                    <button type="button" data-alertes-arreter hidden>Arrêter les alertes</button>
                </form>
                <p data-alertes-message role="status"></p>
            </section>
        @endif
        @if ($organisation->reseaux)
            <nav aria-label="Réseaux sociaux">
                @foreach (array_intersect_key(\App\Models\Organisation::RESEAUX, $organisation->reseaux) as $cle => $nom)
                    @if (! $loop->first) · @endif<a href="{{ $organisation->reseaux[$cle] }}" target="_blank" rel="noopener me">{{ $nom }}</a>
                @endforeach
            </nav>
        @endif
        <nav aria-label="Pages légales">
            <a href="/guide">Guide</a> ·
            <a href="/contact">Contact</a> ·
            <a href="/confidentialite">Confidentialité</a> ·
            <a href="/conditions-utilisation">Conditions d’utilisation</a> ·
            <a href="/cookies">Cookies</a>
        </nav>
        @if ($organisation->estVerifiee())
            <p><small>Organisateur vérifié</small></p>
        @endif
        @if ($mention = \App\Support\Filigrane::pour($organisation))
            <p><small>{{ $mention }}</small></p>
        @endif
    </footer>
</body>
</html>
