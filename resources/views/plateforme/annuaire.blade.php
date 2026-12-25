{{-- Gabarit provisoire : le design arrivera avec la charte graphique. --}}
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Tournois · {{ \App\Support\Marque::nom() }}</title>
    <meta name="description" content="Tous les tournois de football : inscriptions ouvertes, scores et résultats.">
    @if ($favicon = \App\Support\Marque::favicon())<link rel="icon" href="{{ $favicon }}">@endif
    @include('organisation.partials.base')
</head>
<body>
    <a class="evitement" href="#contenu">Aller au contenu</a>
    <header>
        <strong>{{ \App\Support\Marque::nom() }}</strong>
        <nav aria-label="Menu"><a href="/espace">Espace équipe</a> · <a href="/organisateur">Espace organisateur</a></nav>
    </header>
    <main id="contenu" tabindex="-1">
        <h1>Trouver un tournoi</h1>
        <form method="get" action="/" role="search">
            <label>Tournoi, ville ou organisateur <input type="search" name="q" value="{{ $recherche }}" maxlength="80"></label>
            <label>État
                <select name="etat">
                    <option value="">Tous</option>
                    @foreach (['ouverts' => 'Inscriptions ouvertes', 'en-cours' => 'En cours', 'termines' => 'Terminés'] as $valeur => $libelle)
                        <option value="{{ $valeur }}" @selected($etat === $valeur)>{{ $libelle }}</option>
                    @endforeach
                </select>
            </label>
            <button type="submit">Chercher</button>
        </form>
        @forelse ($tournois as $tournoi)
            <article>
                <h2><a href="{{ route('organisation.tournoi', ['organisation' => $tournoi->organisation->slug, 'tournoi' => $tournoi->slug]) }}">{{ $tournoi->nom }}</a></h2>
                <p>
                    {{ $tournoi->statut->getLabel() }}@if ($tournoi->date_debut) · à partir du {{ $tournoi->date_debut->translatedFormat('j F Y') }}@endif{{ $tournoi->lieu ? ' · '.$tournoi->lieu : '' }}<br>
                    <a href="{{ route('organisation.accueil', ['organisation' => $tournoi->organisation->slug]) }}">{{ $tournoi->organisation->nom }}</a>{{ $tournoi->organisation->estVerifiee() ? ' · Organisateur vérifié' : '' }}
                </p>
            </article>
        @empty
            <p>Aucun tournoi trouvé.</p>
        @endforelse
        <nav aria-label="Pages">
            @if ($tournois->previousPageUrl())<a href="{{ $tournois->previousPageUrl() }}">Page précédente</a>@endif
            @if ($tournois->nextPageUrl())<a href="{{ $tournois->nextPageUrl() }}">Page suivante</a>@endif
        </nav>
        <p>Vous organisez un tournoi ? <a href="/organisateur/register">Créez votre espace</a>.</p>
    </main>
</body>
</html>
