@extends('organisation.layout')

@section('titre', $club->nom)

@section('tete')
    <section class="nuit bandeau">
        <div class="cadre">
            <h1>@include('organisation.partials.logo-equipe', ['equipe' => collect($saisons)->pluck('equipe')->first(fn ($equipe) => filled($equipe->logo))]){{ $club->nom }}</h1>
            <p>
                {{ $totaux['tournois'] }} tournoi{{ $totaux['tournois'] > 1 ? 's' : '' }} ·
                {{ $totaux['joues'] }} match{{ $totaux['joues'] > 1 ? 's' : '' }} :
                {{ $totaux['gagnes'] }} G, {{ $totaux['nuls'] }} N, {{ $totaux['perdus'] }} P ·
                {{ $totaux['bp'] }} buts marqués, {{ $totaux['bc'] }} encaissés
                @if ($totaux['pct_victoires'] !== null) · {{ $totaux['pct_victoires'] }} % de victoires @endif
                @if ($totaux['titres']) · {{ $totaux['titres'] }} titre{{ $totaux['titres'] > 1 ? 's' : '' }}@endif
            </p>
        </div>
    </section>
@endsection

@section('contenu')
    <article>
        <h2>Parcours</h2>
        <table>
            <thead>
                <tr><th scope="col">Tournoi</th><th scope="col"><abbr title="Matchs joués">J</abbr></th><th scope="col"><abbr title="Gagnés">G</abbr></th><th scope="col"><abbr title="Nuls">N</abbr></th><th scope="col"><abbr title="Perdus">P</abbr></th><th scope="col">Buts</th></tr>
            </thead>
            <tbody>
                @foreach ($saisons as $ligne)
                    <tr>
                        <td>
                            {{ $ligne['tournoi']->nom }}@if ($ligne['organisation'] && ! $ligne['organisation']->is($organisation)) ({{ $ligne['organisation']->nom }})@endif
                            @if ($ligne['resultat'])<br><strong>{{ $ligne['resultat'] }}</strong>@endif
                            @if ($ligne['equipe']->president)<br><small>Président : <a href="/presidents/{{ $ligne['equipe']->president->ulid }}">{{ $ligne['equipe']->president->name }}</a></small>@endif
                            @if ($ligne['equipe']->ficheEntraineur)<br><small>Entraîneur : <a href="/entraineurs/{{ $ligne['equipe']->ficheEntraineur->slug }}">{{ $ligne['equipe']->ficheEntraineur->nom }}</a></small>@endif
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
