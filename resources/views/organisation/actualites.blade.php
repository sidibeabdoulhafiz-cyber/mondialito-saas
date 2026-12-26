@extends('organisation.layout')

@section('titre', $sujet ? 'Actualités : '.$sujet : 'Actualités')
@section('description', $sujet ? 'Toutes les actualités de '.$organisation->nom.' sur « '.$sujet.' ».' : 'Résultats, annonces et temps forts de '.$organisation->nom.'.')

@push('meta')
    <link rel="alternate" type="application/rss+xml" title="Actualités" href="/actualites/flux.xml">
@endpush

@section('tete')
    <section class="nuit bandeau">
        <div class="cadre">
            <h1>Actualités{{ $sujet || $categorie ? ' · '.($sujet ?? $categorie) : '' }}</h1>
        </div>
    </section>
@endsection

@section('contenu')
    <form method="get" action="/actualites" role="search">
        <p><label>Chercher un article <input type="search" name="q" value="{{ $recherche }}" maxlength="80"></label>
        <button type="submit">Chercher</button></p>
    </form>

    @if ($categories->isNotEmpty())
        <nav class="onglets" aria-label="Rubriques">
            <a href="/actualites" @if (! $categorie) aria-current="page" @endif>Toutes</a>
            @foreach ($categories as $nom)
                <a href="/actualites?categorie={{ urlencode($nom) }}" @if ($nom === $categorie) aria-current="page" @endif>{{ $nom }}</a>
            @endforeach
        </nav>
    @endif

    @if ($actualites->isEmpty())
        <p class="rien">{{ $recherche === '' ? 'Aucune actualité pour le moment.' : 'Aucun article pour « '.$recherche.' ».' }}</p>
    @else
        <div class="grille">
            @foreach ($actualites as $actualite)
            <article>
                @if ($actualite->urlImage())<img class="vignette" src="{{ $actualite->urlImage() }}" alt="" width="352" height="198" loading="lazy" decoding="async">@endif
                <h2><a href="/actualites/{{ $actualite->slug }}">{{ $actualite->titre }}</a></h2>
                <p>{{ $actualite->published_at?->translatedFormat('j F Y') }}@if ($actualite->categorie) · {{ $actualite->categorie }}@endif</p>
                <p>{{ $actualite->extrait() }}</p>
            </article>
            @endforeach
        </div>
    @endif

    {{ $actualites->links() }}
    @include('organisation.partials.annonces')
@endsection
