@extends('organisation.layout')

@section('titre', $circuit->nom)

@section('tete')
    <section class="nuit bandeau">
        <div class="cadre">
            <h1>{{ $circuit->nom }}</h1>
            @if ($circuit->description)<p>{{ $circuit->description }}</p>@endif
        </div>
    </section>
@endsection

@section('contenu')
    <h2>Classement général</h2>
    @if ($classement->isEmpty())
        <p class="rien">Le classement commencera à la fin du premier tournoi.</p>
    @else
        <table>
            <thead><tr><th scope="col"><abbr title="Rang">#</abbr></th><th scope="col">Équipe</th><th scope="col">Points</th><th scope="col">Titres</th><th scope="col">Tournois</th></tr></thead>
            <tbody>
                @foreach ($classement as $ligne)
                    <tr><td>{{ $ligne['rang'] }}</td><td>{{ $ligne['nom'] }}</td><td>{{ $ligne['points'] }}</td><td>{{ $ligne['titres'] }}</td><td>{{ $ligne['tournois'] }}</td></tr>
                @endforeach
            </tbody>
        </table>
    @endif

    <h2>Tournois du circuit</h2>
    <ul class="liste">
        @foreach ($tournois as $tournoi)
            <li><a href="/tournois/{{ $tournoi->slug }}">{{ $tournoi->nom }}</a> · {{ $tournoi->statut->getLabel() }}</li>
        @endforeach
    </ul>

    <h2>Barème</h2>
    <ul class="liste">
        @foreach (\App\Models\Circuit::PLACES as $place => $libelle)
            <li>{{ $libelle }} : {{ $circuit->bareme[$place] ?? 0 }} pt(s)</li>
        @endforeach
    </ul>
@endsection
