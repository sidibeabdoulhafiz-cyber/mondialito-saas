{{-- Gabarit provisoire : le design arrivera avec la charte graphique. --}}
@extends('organisation.layout')

@section('titre', $sujet ? 'Actualités : '.$sujet : 'Actualités')
@section('description', $sujet ? 'Toutes les actualités de '.$organisation->nom.' sur « '.$sujet.' ».' : 'Résultats, annonces et temps forts de '.$organisation->nom.'.')

@push('meta')
    <link rel="alternate" type="application/rss+xml" title="Actualités" href="/actualites/flux.xml">
@endpush

@section('contenu')
    <h1>Actualités{{ $sujet || $categorie ? ' · '.($sujet ?? $categorie) : '' }}</h1>
    <form method="get" action="/actualites" role="search">
        <p><label>Chercher un article <input type="search" name="q" value="{{ $recherche }}" maxlength="80"></label>
        <button type="submit">Chercher</button></p>
    </form>

    @if ($categories->isNotEmpty())
        <p>
            <a href="/actualites">Toutes</a>
            @foreach ($categories as $nom)
                · <a href="/actualites?categorie={{ urlencode($nom) }}">{{ $nom }}</a>
            @endforeach
        </p>
    @endif

    @forelse ($actualites as $actualite)
        <article>
            @if ($actualite->urlImage())<img class="vignette" src="{{ $actualite->urlImage() }}" alt="" width="352" height="198" loading="lazy" decoding="async">@endif
            <h2><a href="/actualites/{{ $actualite->slug }}">{{ $actualite->titre }}</a></h2>
            <p>{{ $actualite->published_at?->translatedFormat('j F Y') }}@if ($actualite->categorie) · {{ $actualite->categorie }}@endif</p>
            <p>{{ $actualite->extrait() }}</p>
        </article>
    @empty
        <p>{{ $recherche === '' ? 'Aucune actualité pour le moment.' : 'Aucun article pour « '.$recherche.' ».' }}</p>
    @endforelse

    {{ $actualites->links() }}
    @include('organisation.partials.annonces')
@endsection
