@extends('organisation.layout')

@section('titre', $nom.' · '.$libelle)

@section('tete')
    <section class="nuit bandeau">
        <div class="cadre">
            <p>{{ $libelle }}</p>
            <h1>{{ $nom }}</h1>
            <p>
                {{ $totaux['tournois'] }} équipe{{ $totaux['tournois'] > 1 ? 's' : '' }} ·
                {{ $totaux['joues'] }} match{{ $totaux['joues'] > 1 ? 's' : '' }} :
                {{ $totaux['gagnes'] }} G, {{ $totaux['nuls'] }} N, {{ $totaux['perdus'] }} P
                @if ($totaux['pct_victoires'] !== null) · {{ $totaux['pct_victoires'] }} % de victoires @endif
                @if ($totaux['titres']) · {{ $totaux['titres'] }} titre{{ $totaux['titres'] > 1 ? 's' : '' }}@endif
            </p>
        </div>
    </section>
@endsection

@section('contenu')
    <article>
        <h2>Équipes {{ $libelle === 'Entraîneur' ? 'entraînées' : 'présidées' }}</h2>
        <table>
            <thead>
                <tr><th scope="col">Équipe</th><th scope="col"><abbr title="Matchs joués">J</abbr></th><th scope="col"><abbr title="Gagnés">G</abbr></th><th scope="col"><abbr title="Nuls">N</abbr></th><th scope="col"><abbr title="Perdus">P</abbr></th><th scope="col">Buts</th></tr>
            </thead>
            <tbody>
                @foreach ($saisons as $ligne)
                    <tr>
                        <td>
                            @if ($ligne['equipe']->club)<a href="/clubs/{{ $ligne['equipe']->club->slug }}">{{ $ligne['equipe']->nom }}</a>@else{{ $ligne['equipe']->nom }}@endif
                            <br><small>{{ $ligne['tournoi']->nom }}@if ($ligne['organisation'] && ! $ligne['organisation']->is($organisation)){{ ' ('.$ligne['organisation']->nom.')' }}@endif</small>
                            @if ($ligne['resultat'])<br><strong>{{ $ligne['resultat'] }}</strong>@endif
                        </td>
                        <td>{{ $ligne['joues'] }}</td>
                        <td>{{ $ligne['gagnes'] }}</td>
                        <td>{{ $ligne['nuls'] }}</td>
                        <td>{{ $ligne['perdus'] }}</td>
                        <td>{{ $ligne['bp'] }} – {{ $ligne['bc'] }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </article>
@endsection
