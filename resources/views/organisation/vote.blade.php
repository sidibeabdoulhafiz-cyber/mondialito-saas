{{-- Gabarit provisoire : le design arrivera avec la charte graphique. --}}
@extends('organisation.layout')

@section('titre', $vote->titre)

@section('contenu')
    <article>
        <h1>{{ $vote->titre }}</h1>
        <p>
            {{ $vote->libelleEtat() }}
            @if ($vote->tournoi) · <a href="/tournois/{{ $vote->tournoi->slug }}">{{ $vote->tournoi->nom }}</a>@endif
            @if ($vote->fin_at && $vote->etat() !== 'clos') · clôture le {{ $vote->fin_at->translatedFormat('j F à H\hi') }}@endif
        </p>

        @if ($vote->description)
            <p>{{ $vote->description }}</p>
        @endif

        @if ($vote->estOuvert())
            <p><a href="{{ $lienVoter }}"><strong>Voter</strong></a> ({{ $vote->estGratuit() ? 'une voix par compte' : $vote->regleAffichee() }}, compte créé en une minute)</p>
        @endif

        <h2>{{ $resultats !== null ? 'Résultats' : 'Candidats' }}</h2>
        <ol>
            @if ($resultats !== null)
                @foreach ($resultats as $ligne)
                    <li>{{ $ligne['candidat']->nom }}@if ($ligne['candidat']->precision) ({{ $ligne['candidat']->precision }})@endif : {{ $ligne['voix'] }} voix, {{ $ligne['part'] }} %</li>
                @endforeach
            @else
                @foreach ($candidats as $candidat)
                    <li>{{ $candidat->nom }}@if ($candidat->precision) ({{ $candidat->precision }})@endif</li>
                @endforeach
            @endif
        </ol>
    </article>
@endsection
