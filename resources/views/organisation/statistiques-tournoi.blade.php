@extends('organisation.layout')

@section('titre', 'Statistiques · '.$tournoi->nom)
@section('description', 'Statistiques du tournoi '.$tournoi->nom.' : meilleurs buteurs, attaques, défenses, discipline.')

@section('tete')
    <section class="nuit bandeau">
        <div class="cadre">
            <p><a href="/tournois/{{ $tournoi->slug }}">{{ $tournoi->nom }}</a></p>
            <h1>Statistiques</h1>
        </div>
    </section>
@endsection

@section('contenu')
    <dl class="chiffres">
        @foreach (['matchs' => 'Matchs joués', 'buts' => 'Buts', 'moyenne' => 'Buts par match', 'jaunes' => 'Cartons jaunes', 'rouges' => 'Cartons rouges', 'contre_son_camp' => 'Contre son camp'] as $cle => $libelle)
            <div><dt>{{ $libelle }}</dt><dd>{{ $chiffres[$cle] === null ? '—' : str_replace('.', ',', (string) $chiffres[$cle]) }}</dd></div>
        @endforeach
    </dl>

    <h2>Meilleurs buteurs</h2>
    <ol class="liste">
        @forelse ($buteurs as $ligne)
            <li>@if ($ligne['joueur']->sportif)<a href="/joueurs/{{ $ligne['joueur']->sportif->slug }}">{{ $ligne['joueur']->nomComplet() }}</a>@else{{ $ligne['joueur']->nomComplet() }}@endif{{ ' ('.$ligne['joueur']->equipe->nom.')' }} : {{ $ligne['buts'] }}</li>
        @empty
            <li>{{ $chiffres['sans_buteur'] ? 'Buteurs pas encore connus.' : 'Aucun but enregistré pour le moment.' }}</li>
        @endforelse
    </ol>
    @if ($chiffres['sans_buteur'])
        <p><small>{{ $chiffres['sans_buteur'] }} but{{ $chiffres['sans_buteur'] > 1 ? 's' : '' }} sans buteur connu : compté{{ $chiffres['sans_buteur'] > 1 ? 's' : '' }} dans les scores et les classements.</small></p>
    @endif

    @foreach (['Meilleures attaques' => $attaques, 'Meilleures défenses' => $defenses] as $titre => $lignes)
        <h2>{{ $titre }}</h2>
        <ol class="liste">
            @forelse ($lignes as $ligne)
                <li>@include('organisation.partials.logo-equipe', ['equipe' => $ligne['equipe']])@if ($ligne['equipe']->club)<a href="/clubs/{{ $ligne['equipe']->club->slug }}">{{ $ligne['equipe']->nom }}</a>@else{{ $ligne['equipe']->nom }}@endif : {{ $loop->parent->first ? $ligne['buts_marques'].' marqués' : $ligne['buts_encaisses'].' encaissés' }} en {{ $ligne['joues'] }} match{{ $ligne['joues'] > 1 ? 's' : '' }}</li>
            @empty
                <li>Pas encore de match terminé.</li>
            @endforelse
        </ol>
    @endforeach

    <h2>Discipline</h2>
    <ul class="liste">
        @forelse ($discipline as $ligne)
            <li>{{ $ligne['equipe']?->nom }} : {{ $ligne['jaunes'] }} jaune{{ $ligne['jaunes'] > 1 ? 's' : '' }}, {{ $ligne['rouges'] }} rouge{{ $ligne['rouges'] > 1 ? 's' : '' }}</li>
        @empty
            <li>Aucun carton.</li>
        @endforelse
    </ul>

    @if ($contre_son_camp->isNotEmpty())
        <h2>Buts contre son camp</h2>
        <ul class="liste">
            @foreach ($contre_son_camp as $but)
                <li>{{ $but->joueur && ! $but->joueur->inconnu ? $but->joueur->nomComplet() : 'Joueur inconnu' }} ({{ $but->equipe?->nom }})@if ($but->minute !== null){{ ' '.$but->minute."'" }}@endif · <a href="/tournois/{{ $tournoi->slug }}/matchs/{{ $but->rencontre->ulid }}">{{ $but->rencontre->affiche() }}</a></li>
            @endforeach
        </ul>
    @endif
    @include('organisation.partials.annonces')
@endsection
