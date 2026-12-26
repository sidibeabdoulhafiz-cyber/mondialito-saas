@extends('organisation.layout')

@section('titre', 'Accueil')

@section('contenu')
    <h1>{{ $organisation->nom }}</h1>

    @if ($actualites->isNotEmpty())
        <h2>Actualités</h2>
        @foreach ($actualites as $actualite)
            <article>
                @if ($actualite->urlImage())<img class="vignette" src="{{ $actualite->urlImage() }}" alt="" width="352" height="198" loading="lazy" decoding="async">@endif
                <h3><a href="/actualites/{{ $actualite->slug }}">{{ $actualite->titre }}</a></h3>
                <p>{{ $actualite->published_at?->translatedFormat('j F Y') }} · {{ $actualite->extrait() }}</p>
            </article>
        @endforeach
        <p><a href="/actualites">Toutes les actualités</a></p>
    @endif

    @if ($aDesBillets || $aDesVotes)
        <ul>
            @if ($aDesBillets)<li><a href="/billets">Billetterie</a></li>@endif
            @if ($aDesVotes)<li><a href="/votes">Votes</a></li>@endif
        </ul>
    @endif

    <h2>Tournois</h2>

    @forelse ($tournois as $tournoi)
        <article>
            @if ($tournoi->urlImage('photo_couverture'))<img class="vignette" src="{{ $tournoi->urlImage('photo_couverture') }}" alt="" width="352" height="198" loading="lazy" decoding="async">@endif
            <h3><a href="/tournois/{{ $tournoi->slug }}">{{ $tournoi->nom }}</a></h3>
            <p>
                {{ $tournoi->statut->getLabel() }}
                @if ($tournoi->date_debut)
                    · à partir du {{ $tournoi->date_debut->translatedFormat('j F Y') }}
                @endif
                @if ($tournoi->lieu)
                    · {{ $tournoi->lieu }}
                @endif
            </p>
        </article>
    @empty
        <p>Aucun tournoi pour le moment.</p>
    @endforelse
    @if ($circuits->isNotEmpty())
        <h2>Circuits</h2>
        <ul>
            @foreach ($circuits as $circuit)
                <li><a href="/circuits/{{ $circuit->slug }}">{{ $circuit->nom }}</a></li>
            @endforeach
        </ul>
    @endif
    @include('organisation.partials.annonces')
@endsection
