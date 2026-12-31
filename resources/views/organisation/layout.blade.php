{{-- Habillage des pages publiques. Une page de tournoi passe « tournoiDeLaPage » : logo, couleurs et partenaires sont les siens. --}}
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    @hasSection('description')<meta name="description" content="@yield('description')">@endif

    <link rel="canonical" href="{{ url()->current() }}">
    @php
        $metas = $__env->yieldPushContent('meta');
        $tournoiDeLaPage ??= null;
        $charte = \App\Support\Marque::pour($organisation, $tournoiDeLaPage);
        $menu = \App\Support\MenuPublic::pour($organisation, $tournoiDeLaPage);
        $alertes = \App\Support\Push\AlertesPush::disponibles($organisation);
        $logo = \App\Support\Marque::logoDe($charte);
        $logoDuTournoi = $tournoiDeLaPage && $tournoiDeLaPage->logo;
    @endphp
    {!! $metas !!}
    @if ($alertes)
        <meta name="csrf-token" content="{{ csrf_token() }}">
        <meta name="alertes-cle" content="{{ config('services.webpush.cle_publique') }}">
        @vite('resources/js/alertes.js')
    @endif
    @if ($favicon = \App\Support\Marque::favicon())<link rel="icon" href="{{ $favicon }}">@endif
    @include('organisation.partials.base')
    {{-- Partage et moteurs de recherche : une page qui donne ses propres valeurs les garde. --}}
    <meta property="og:site_name" content="{{ $organisation->nom }}">
    <meta property="og:type" content="website">
    <meta property="og:locale" content="fr_CI">
    <meta property="og:url" content="{{ url()->current() }}">
    @unless (str_contains($metas, 'og:title'))<meta property="og:title" content="@yield('titre') · {{ $organisation->nom }}">@endunless
    @if (! str_contains($metas, 'og:description') && $__env->hasSection('description'))<meta property="og:description" content="@yield('description')">@endif
    @if (! str_contains($metas, '"og:image"') && ($image = $logo ?? \App\Support\Marque::logo()))<meta property="og:image" content="{{ $image }}">@endif
    @unless (str_contains($metas, 'twitter:card'))<meta name="twitter:card" content="summary">@endunless
    @include('partials.navigation-rapide')
    @stack('scripts')
    <title>@yield('titre') · {{ $organisation->nom }}</title>
</head>
<body>
    @includeWhen(\App\Support\Exploitation\Demo::estActive(), 'organisation.partials.demo')
    <a class="evitement" href="#contenu">Aller au contenu</a>
    @php($fete = request()->routeIs('organisation.accueil') ? \App\Support\Fetes::enCours($organisation) : null)
    <header class="haut">
        <div class="cadre">
            <a class="logo" href="{{ $logoDuTournoi ? '/tournois/'.$tournoiDeLaPage->slug : '/' }}">
                @if ($logo)
                    <img src="{{ $logo }}" alt="{{ $logoDuTournoi ? $tournoiDeLaPage->nom : $organisation->nom }}" height="44">
                @else
                    {{ $organisation->nom }}
                @endif
            </a>
            <nav class="menu" aria-label="Menu">
                @foreach ($menu->barre() as $lien)
                    <a href="{{ $lien['lien'] }}" @if (\App\Support\MenuPublic::estOuvert($lien['lien'])) aria-current="page" @endif>{{ $lien['nom'] }}</a>
                @endforeach
            </nav>
            <a class="compte" href="{{ $menu->compte }}" aria-label="Espace équipe">@include('organisation.partials.icone', ['nom' => 'Compte'])</a>
        </div>
    </header>
    @if ($fete)
        @include('organisation.partials.fetes.haut')
    @endif
    <main id="contenu" tabindex="-1">
        @yield('tete')
        <div class="page">
            @yield('contenu')
        </div>
        @includeWhen($tournoiDeLaPage, 'organisation.partials.partenaires')
    </main>
    @if ($fete === 'noel')
        @include('organisation.partials.fetes.scene')
    @endif
    <footer class="pied">
        <div class="cadre">
            <div>
                <h2>{{ $organisation->nom }}</h2>
                @if ($organisation->estVerifiee())<p>Organisateur vérifié</p>@endif
                @if ($organisation->reseaux)
                    <nav aria-label="Réseaux sociaux">
                        <ul>
                            @foreach (array_intersect_key(\App\Models\Organisation::RESEAUX, $organisation->reseaux) as $cle => $nom)
                                <li><a href="{{ $organisation->reseaux[$cle] }}" target="_blank" rel="noopener me">{{ $nom }}</a></li>
                            @endforeach
                        </ul>
                    </nav>
                @endif
                @if ($alertes)
                    <section data-alertes aria-label="Alertes">
                        <form>
                            <strong>Recevoir les alertes sur ce téléphone</strong>
                            @foreach (\App\Models\AbonnementPush::themes() as $valeur => $libelle)
                                <label><input type="checkbox" name="themes" value="{{ $valeur }}" @checked($valeur !== 'annonces')> {{ $libelle }}</label>
                            @endforeach
                            <button type="submit">Activer</button>
                            <button type="button" data-alertes-arreter hidden>Arrêter les alertes</button>
                        </form>
                        <p data-alertes-message role="status"></p>
                    </section>
                @endif
            </div>
            <nav aria-label="Aide">
                <h2>Aide</h2>
                <ul>
                    <li><a href="/guide">Guide</a></li>
                    <li><a href="/contact">Contact</a></li>
                    <li><a href="{{ $menu->compte }}">Espace équipe</a></li>
                </ul>
            </nav>
            <nav aria-label="Pages légales">
                <h2>Informations</h2>
                <ul>
                    <li><a href="/confidentialite">Confidentialité</a></li>
                    <li><a href="/conditions-utilisation">Conditions d’utilisation</a></li>
                    <li><a href="/cookies">Cookies</a></li>
                </ul>
            </nav>
        </div>
        @if ($mention = \App\Support\Filigrane::pour($organisation))
            <div class="cadre fin"><p>{{ $mention }}</p></div>
        @endif
    </footer>
    <nav class="barre" aria-label="Menu du téléphone">
        <ul>
            @foreach ($menu->onglets() as $lien)
                <li><a href="{{ $lien['lien'] }}" @if (\App\Support\MenuPublic::estOuvert($lien['lien'])) aria-current="page" @endif>@include('organisation.partials.icone', ['nom' => $lien['icone'] ?? $lien['nom']]){{ $lien['nom'] }}</a></li>
            @endforeach
            <li>
                <details>
                    <summary>@include('organisation.partials.icone', ['nom' => 'Plus'])Plus</summary>
                    <div class="plus">
                        @foreach ([...$menu->suite(), ['nom' => 'Espace équipe', 'lien' => $menu->compte, 'icone' => 'Compte']] as $lien)
                            <a href="{{ $lien['lien'] }}" @if (\App\Support\MenuPublic::estOuvert($lien['lien'])) aria-current="page" @endif>@include('organisation.partials.icone', ['nom' => $lien['icone'] ?? $lien['nom']]){{ $lien['nom'] }}</a>
                        @endforeach
                    </div>
                </details>
            </li>
        </ul>
    </nav>
</body>
</html>
