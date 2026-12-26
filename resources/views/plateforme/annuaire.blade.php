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
            <a class="logo" href="/">@if ($logo = \App\Support\Marque::logo())<img src="{{ $logo }}" alt="{{ \App\Support\Marque::nom() }}" height="44">@else{{ \App\Support\Marque::nom() }}@endif</a>
            <a class="bouton" href="/organisateur">Organisateur</a>
            <a class="compte" href="/espace" aria-label="Espace équipe">@include('organisation.partials.icone', ['nom' => 'Compte'])</a>
        </div>
    </header>
    <main id="contenu" tabindex="-1">
        <section class="nuit"><div class="cadre">
            <h1>Trouver un tournoi</h1>
            <p class="repere">Inscriptions, scores et résultats de tous les tournois.</p>
            <form class="recherche" method="get" action="/" role="search">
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
        </div></section>
        <div class="page">
            @if ($tournois->isEmpty())
                <p class="rien">Aucun tournoi trouvé.@if ($recherche !== '' || $etat) <a href="/">Voir tous les tournois</a>@endif</p>
            @else
                <div class="tournois">
                    @foreach ($tournois as $tournoi)
                        @include('organisation.partials.carte-tournoi', [
                            'lien' => route('organisation.tournoi', ['organisation' => $tournoi->organisation->slug, 'tournoi' => $tournoi->slug]),
                            'suite' => new \Illuminate\Support\HtmlString('<p><a href="'.e(route('organisation.accueil', ['organisation' => $tournoi->organisation->slug])).'">'.e($tournoi->organisation->nom).'</a>'.($tournoi->organisation->estVerifiee() ? ' · Organisateur vérifié' : '').'</p>'),
                        ])
                    @endforeach
                </div>
            @endif
            @if ($tournois->hasPages())
                <nav class="boutons" aria-label="Pages">
                    @if ($tournois->previousPageUrl())<a class="bouton clair" href="{{ $tournois->previousPageUrl() }}">Page précédente</a>@endif
                    @if ($tournois->nextPageUrl())<a class="bouton clair" href="{{ $tournois->nextPageUrl() }}">Page suivante</a>@endif
                </nav>
            @endif
        </div>
        <section class="appel" aria-labelledby="organiser"><div class="cadre">
            <h2 id="organiser">Vous organisez un tournoi ?</h2>
            <p class="chapo">Inscriptions, tirage, calendrier, feuilles de match et classements se font au même endroit, depuis un téléphone.</p>
            <ol class="etapes">
                <li><strong>Créez votre tournoi</strong>Choisissez un format prêt à l’emploi, vos dates et vos couleurs.</li>
                <li><strong>Ouvrez les inscriptions</strong>Les présidents inscrivent leur équipe et leurs joueurs. Vous validez.</li>
                <li><strong>Jouez, publiez</strong>Vous saisissez le score, votre page publique et le classement suivent.</li>
            </ol>
            <a class="bouton accent" href="/organisateur/register">Créer mon tournoi</a>
        </div></section>
        @if ($forfaits->isNotEmpty())
            <section class="page" aria-labelledby="forfaits">
                <h2 id="forfaits">Les forfaits</h2>
                <ul class="offres">
                    @foreach ($forfaits as $forfait)
                        <li @class(['choisie' => $forfait->mis_en_avant])>
                            <h3>{{ $forfait->nom }}</h3>
                            <p class="prix">{{ number_format($forfait->prix, 0, ',', ' ') }} F @if ($forfait->prix && $forfait->periode)<small>{{ \App\Models\Forfait::PERIODES[$forfait->periode] ?? $forfait->periode }}</small>@endif</p>
                            @if ($forfait->description)<p>{{ $forfait->description }}</p>@endif
                            <ul>@foreach ($forfait->avantages ?? [] as $avantage)<li>{{ $avantage }}</li>@endforeach</ul>
                            <a @class(['bouton', 'clair' => ! $forfait->mis_en_avant]) href="/organisateur/register">Commencer</a>
                        </li>
                    @endforeach
                </ul>
            </section>
        @endif
    </main>
    <footer class="pied"><div class="cadre">
        <div><h2>{{ \App\Support\Marque::nom() }}</h2></div>
        <nav aria-label="Espaces"><ul>
            <li><a href="/organisateur">Espace organisateur</a></li>
            <li><a href="/espace">Espace équipe</a></li>
        </ul></nav>
    </div></footer>
</body>
</html>
