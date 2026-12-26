{{-- Gabarit provisoire : le design arrivera avec la charte graphique. --}}
@extends('organisation.layout')

@section('titre', 'Actualités')

@section('contenu')
    <h1>Actualités{{ $categorie ? ' · '.$categorie : '' }}</h1>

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
        <p>Aucune actualité pour le moment.</p>
    @endforelse

    {{ $actualites->links() }}
    @include('organisation.partials.annonces')
@endsection
