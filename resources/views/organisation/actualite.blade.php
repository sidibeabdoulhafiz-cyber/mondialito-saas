{{-- Gabarit provisoire : le design arrivera avec la charte graphique. --}}
@extends('organisation.layout')

@section('titre', $actualite->titre)

@section('contenu')
    <article>
        <h1>{{ $actualite->titre }}</h1>
        <p>
            {{ $actualite->published_at?->translatedFormat('j F Y') }}
            @if ($actualite->categorie) · <a href="/actualites?categorie={{ urlencode($actualite->categorie) }}">{{ $actualite->categorie }}</a>@endif
            @if ($actualite->tournoi) · <a href="/tournois/{{ $actualite->tournoi->slug }}">{{ $actualite->tournoi->nom }}</a>@endif
        </p>
        @if ($actualite->resume)
            <p><strong>{{ $actualite->resume }}</strong></p>
        @endif

        {!! $actualite->contenuHtml() !!}

        <p><a href="https://wa.me/?text={{ rawurlencode($actualite->titre.' : '.url()->current()) }}" target="_blank" rel="noopener">Partager sur WhatsApp</a></p>
    </article>

    @if ($autres->isNotEmpty())
        <h2>À lire aussi</h2>
        <ul>
            @foreach ($autres as $autre)
                <li><a href="/actualites/{{ $autre->slug }}">{{ $autre->titre }}</a></li>
            @endforeach
        </ul>
    @endif
    @include('organisation.partials.annonces')
@endsection
