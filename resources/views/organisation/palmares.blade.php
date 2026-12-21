{{-- Gabarit provisoire : le design arrivera avec la charte graphique. --}}
@extends('organisation.layout')

@section('titre', 'Palmarès')

@section('contenu')
    <h1>Palmarès</h1>
    <p>Titres et distinctions de chaque édition, validés par l’organisation.</p>
    <form method="get" action="/palmares" role="search">
        <label>Chercher une équipe, un joueur ou un tournoi <input type="search" name="q" value="{{ $recherche }}"></label>
        <button type="submit">Chercher</button>
    </form>

    @if ($titrees->isNotEmpty())
        <h2>Équipes les plus titrées</h2>
        <ol>
            @foreach ($titrees as $equipe)
                <li>{{ $equipe['nom'] }} : {{ $equipe['titres'] }} titre{{ $equipe['titres'] > 1 ? 's' : '' }}</li>
            @endforeach
        </ol>
    @endif

    @forelse ($editions as $edition)
        <section>
            <h2>{{ $edition['tournoi']->nom }}</h2>
            <ul>
                @foreach ($edition['distinctions'] as $distinction)
                    <li><strong>{{ $distinction->intitule() }}</strong> : {{ $distinction->laureat() }}@if ($distinction->valeur){{ ' ('.$distinction->valeur.')' }}@endif</li>
                @endforeach
            </ul>
            <p><a href="/tournois/{{ $edition['tournoi']->slug }}">Voir l’édition</a></p>
        </section>
    @empty
        <p>{{ $aucunHistorique ? 'Le palmarès sera publié à la fin de la première édition.' : 'Aucun résultat pour cette recherche.' }}</p>
    @endforelse
@endsection
