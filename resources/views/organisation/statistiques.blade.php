@extends('organisation.layout')

@section('titre', 'Statistiques et carrières')
@section('description', 'Carrières des joueurs, bilans des équipes, présidents et entraîneurs des tournois de '.$organisation->nom.'.')

@section('tete')
    <section class="nuit bandeau">
        <div class="cadre">
            <h1>Statistiques et carrières</h1>
        </div>
    </section>
@endsection

@section('contenu')
    <nav class="onglets" aria-label="Que chercher ?">
        @foreach ($onglets as $cle => $choix)
            <a href="/statistiques?{{ http_build_query(array_filter(['voir' => $cle, 'q' => $recherche])) }}" @if ($cle === $onglet) aria-current="page" @endif>{{ $choix['libelle'] }}</a>
        @endforeach
    </nav>
    <form method="get" action="/statistiques" role="search">
        <input type="hidden" name="voir" value="{{ $onglet }}">
        <p><label>Chercher un nom <input type="search" name="q" value="{{ $recherche }}" maxlength="80"></label>
        <button type="submit">Chercher</button></p>
    </form>

    <h2>{{ $onglets[$onglet]['libelle'] }}</h2>
    @if ($resultats->isEmpty())
        <p class="rien">{{ $recherche === '' ? 'Personne pour le moment.' : 'Aucun résultat pour « '.$recherche.' ».' }}</p>
    @else
        <ul class="liste">
            @foreach ($resultats as $fiche)
                <li><a href="{{ $fiche['lien'] }}">{{ $fiche['nom'] }}</a></li>
            @endforeach
        </ul>
        {{ $resultats->links() }}
    @endif
@endsection
