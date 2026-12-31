@extends('plateforme.layout')

@section('titre', 'Nos partenaires')
@section('description', 'Les partenaires de '.\App\Support\Marque::nom().' et ce qu’ils offrent aux organisateurs de tournois de football.')

@section('contenu')
    <section class="nuit"><div class="cadre">
        <h1>Nos partenaires</h1>
        <p class="repere">Ce qu’ils offrent aux organisateurs de tournois.</p>
    </div></section>
    <div class="page">
        <div class="grille">
            @foreach ($offres as $offre)
                <article>
                    @if ($offre->urlImage('logo'))<img class="marque" src="{{ $offre->urlImage('logo') }}" alt="{{ $offre->partenaire }}" width="160" height="64" loading="lazy" decoding="async">@endif
                    <h2>{{ $offre->titre }}</h2>
                    <p><strong>{{ $offre->partenaire }}</strong></p>
                    @if ($offre->description)<p>{{ $offre->description }}</p>@endif
                    @if ($offre->conditions)<p><small>{{ $offre->conditions }}</small></p>@endif
                </article>
            @endforeach
        </div>
        <p>L’offre s’ouvre dans votre espace organisateur, à la page « Avantages et parrainage ».</p>
        <p class="boutons"><a class="bouton" href="/organisateur/register">Créer mon tournoi</a></p>
    </div>
@endsection
