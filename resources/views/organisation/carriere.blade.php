@extends('organisation.layout')

@section('titre', $sportif->nomComplet())

@section('tete')
    <section class="nuit bandeau">
        <div class="cadre">
            <h1>{{ $sportif->nomComplet() }}</h1>
            <p>
                {{ $totaux['tournois'] }} tournoi{{ $totaux['tournois'] > 1 ? 's' : '' }} ·
                {{ $totaux['buts'] }} but{{ $totaux['buts'] > 1 ? 's' : '' }} ·
                {{ $totaux['jaunes'] }} carton{{ $totaux['jaunes'] > 1 ? 's' : '' }} jaune{{ $totaux['jaunes'] > 1 ? 's' : '' }} ·
                {{ $totaux['rouges'] }} rouge{{ $totaux['rouges'] > 1 ? 's' : '' }}
                @if ($totaux['distinctions']) · {{ $totaux['distinctions'] }} distinction{{ $totaux['distinctions'] > 1 ? 's' : '' }}@endif
            </p>
        </div>
    </section>
@endsection

@section('contenu')
    <article>
        <h2>Carrière</h2>
        <table>
            <thead>
                <tr><th scope="col">Tournoi</th><th scope="col">Équipe</th><th scope="col">Matchs</th><th scope="col">Buts</th><th scope="col">Cartons</th></tr>
            </thead>
            <tbody>
                @foreach ($saisons as $ligne)
                    <tr>
                        <td>
                            {{ $ligne['tournoi']->nom }}@if ($ligne['organisation'] && ! $ligne['organisation']->is($organisation)) ({{ $ligne['organisation']->nom }})@endif
                            @foreach ($ligne['distinctions'] as $distinction)<br><strong>{{ $distinction }}</strong>@endforeach
                        </td>
                        <td>{{ $ligne['equipe']->nom }}</td>
                        <td>{{ $ligne['matchs'] }}</td>
                        <td>{{ $ligne['buts'] }}</td>
                        <td>{{ $ligne['jaunes'] }} J · {{ $ligne['rouges'] }} R</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </article>
@endsection
