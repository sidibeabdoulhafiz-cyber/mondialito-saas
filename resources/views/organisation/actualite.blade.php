@extends('organisation.layout')

@section('titre', $actualite->titre)
@section('description', $actualite->extrait())

@if ($organisation->aLaFonction(\App\Enums\Fonction::PartageWhatsapp))
    @push('meta')
        <meta property="og:title" content="{{ $actualite->titre }}">
        <meta property="og:description" content="{{ $actualite->extrait() }}">
        <meta property="og:image" content="{{ url('/visuels/actualite/'.$actualite->slug.'/lien.jpg') }}?v={{ substr(md5((string) $actualite->updated_at), 0, 8) }}">
        <meta property="og:image:width" content="1200">
        <meta property="og:image:height" content="630">
        <meta name="twitter:card" content="summary_large_image">
    @endpush
@endif

@section('tete')
    <section class="nuit bandeau">
        <div class="cadre">
            <h1>{{ $actualite->titre }}</h1>
            <p>
                {{ $actualite->published_at?->translatedFormat('j F Y') }}
                @if ($actualite->categorie) · <a href="/actualites?categorie={{ urlencode($actualite->categorie) }}">{{ $actualite->categorie }}</a>@endif
                @if ($actualite->tournoi) · <a href="/tournois/{{ $actualite->tournoi->slug }}">{{ $actualite->tournoi->nom }}</a>@endif
            </p>
        </div>
    </section>
@endsection

@section('contenu')
    <article>
        @if ($actualite->urlImage())<img class="image-tete" src="{{ $actualite->urlImage() }}" alt="" width="1600" height="900" fetchpriority="high" decoding="async">@endif
        @if ($actualite->resume)
            <p><strong>{{ $actualite->resume }}</strong></p>
        @endif

        {!! $actualite->contenuHtml() !!}

        @if ($sujets = $actualite->sujets())
            <nav class="boutons" aria-label="Sujets">
                @foreach ($sujets as $adresse => $mot)
                    <a class="bouton clair" href="/actualites/sujet/{{ $adresse }}">{{ $mot }}</a>
                @endforeach
            </nav>
        @endif

        <p class="boutons"><a class="bouton" href="https://wa.me/?text={{ rawurlencode(\App\Support\Filigrane::message($actualite->titre.' : '.url()->current(), $organisation)) }}" target="_blank" rel="noopener">Partager sur WhatsApp</a>@if ($organisation->aLaFonction(\App\Enums\Fonction::PartageWhatsapp)) <a class="bouton clair" href="/visuels/actualite/{{ $actualite->slug }}/affiche.jpg?telecharger=1">Télécharger l’affiche</a>@endif</p>
    </article>

    @if ($autres->isNotEmpty())
        <h2>À lire aussi</h2>
        <ul class="liste">
            @foreach ($autres as $autre)
                <li><a href="/actualites/{{ $autre->slug }}">{{ $autre->titre }}</a></li>
            @endforeach
        </ul>
    @endif
    @include('organisation.partials.annonces')
@endsection
