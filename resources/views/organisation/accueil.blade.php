@extends('organisation.layout')

@section('titre', 'Tournois')
@section('description', 'Tournois de football de '.$organisation->nom.($organisation->ville ? ', '.$organisation->ville : '').' : inscriptions, matchs, scores et classements.')

@push('meta')
    {!! \App\Support\DonneesStructurees::balise([\App\Support\DonneesStructurees::organisation($organisation)]) !!}
@endpush

@section('tete')
    <section class="nuit">
        <div class="cadre">
            <h1>{{ $organisation->nom }}</h1>
            @if ($organisation->ville)<p class="repere">{{ $organisation->ville }}</p>@endif
        </div>
        @include('organisation.partials.carrousel')
    </section>
@endsection

@section('contenu')
    @forelse ($tournois as $etat => $duGroupe)
        <h2>{{ $etat }}</h2>
        <div class="tournois">
            @foreach ($duGroupe as $tournoi)
                @include('organisation.partials.carte-tournoi', ['lien' => '/tournois/'.$tournoi->slug])
            @endforeach
        </div>
    @empty
        <p class="rien">Aucun tournoi pour le moment.</p>
    @endforelse

    @if ($aDesBillets || $aDesVotes)
        <ul class="boutons">
            @if ($aDesBillets)<li><a class="bouton" href="/billets">Billetterie</a></li>@endif
            @if ($aDesVotes)<li><a class="bouton clair" href="/votes">Votes</a></li>@endif
        </ul>
    @endif

    @if ($actualites->isNotEmpty())
        <div class="titre-section"><h2>Actualités</h2><p><a href="/actualites">Toutes les actualités</a></p></div>
        <div class="grille">
            @foreach ($actualites as $actualite)
                <article>
                    @if ($actualite->urlImage())<img class="vignette" src="{{ $actualite->urlImage() }}" alt="" width="352" height="198" loading="lazy" decoding="async">@else<div class="vignette vide-image">@include('organisation.partials.icone', ['nom' => 'Actualités'])</div>@endif
                    <h3><a href="/actualites/{{ $actualite->slug }}">{{ $actualite->titre }}</a></h3>
                    <p>{{ $actualite->published_at?->translatedFormat('j F Y') }} · {{ $actualite->extrait() }}</p>
                </article>
            @endforeach
        </div>
    @endif

    @if ($circuits->isNotEmpty())
        <h2>Circuits</h2>
        <ul class="liste">
            @foreach ($circuits as $circuit)
                <li><a href="/circuits/{{ $circuit->slug }}">{{ $circuit->nom }}</a></li>
            @endforeach
        </ul>
    @endif
    @include('organisation.partials.annonces')
@endsection
