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
    <header class="haut">
        <div class="cadre">
            <a class="logo" href="/">@if ($logo = \App\Support\Marque::logo(sombre: true))<img src="{{ $logo }}" alt="{{ \App\Support\Marque::nom() }}" height="44">@else{{ \App\Support\Marque::nom() }}@endif</a>
            <a class="bouton accent" href="/organisateur">Organisateur</a>
            <a class="compte" href="/espace" aria-label="Espace équipe">@include('organisation.partials.icone', ['nom' => 'Compte'])</a>
        </div>
    </header>
    <main id="contenu" tabindex="-1">
        <section class="nuit"><div class="cadre">
            <h1>Trouver un tournoi</h1>
            <p class="repere">Inscriptions, scores et résultats de tous les tournois.</p>
            <div class="boutons"><a class="bouton accent" href="/organisateur/register">Créer mon tournoi</a> <a class="bouton clair" href="/espace">Espace équipe</a></div>
        </div></section>
        <div class="page">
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
        @if ($tournois->isEmpty())
            <p class="rien">Aucun tournoi trouvé.</p>
        @else
            <div class="grille">
                @foreach ($tournois as $tournoi)
                    @include('organisation.partials.carte-tournoi', [
                        'lien' => route('organisation.tournoi', ['organisation' => $tournoi->organisation->slug, 'tournoi' => $tournoi->slug]),
                        'suite' => new \Illuminate\Support\HtmlString('<p><a href="'.e(route('organisation.accueil', ['organisation' => $tournoi->organisation->slug])).'">'.e($tournoi->organisation->nom).'</a>'.($tournoi->organisation->estVerifiee() ? ' · Organisateur vérifié' : '').'</p>'),
                    ])
                @endforeach
            </div>
        @endif
        <nav aria-label="Pages">
            @if ($tournois->previousPageUrl())<a href="{{ $tournois->previousPageUrl() }}">Page précédente</a>@endif
            @if ($tournois->nextPageUrl())<a href="{{ $tournois->nextPageUrl() }}">Page suivante</a>@endif
        </nav>
        <p>Vous organisez un tournoi ? <a href="/organisateur/register">Créez votre espace</a>.</p>
        </div>
    </main>
</body>
</html>
