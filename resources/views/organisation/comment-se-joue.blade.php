@extends('organisation.layout')

@section('titre', 'Comment se joue '.$tournoi->nom)

@section('tete')
    <section class="nuit bandeau">
        <div class="cadre">
            <p><a href="/tournois/{{ $tournoi->slug }}">← {{ $tournoi->nom }}</a></p>
            <h1>Comment se joue le tournoi</h1>
            <p><strong>{{ $format->getLabel() }}</strong> : {{ $format->getDescription() }}</p>
        </div>
    </section>
@endsection

@section('contenu')
    @if ($schemaPoules)
        <section class="encart">
            <h2>Les poules</h2>
            <p>
                {{ count($schemaPoules['poules']) }} poule(s) pour {{ $schemaPoules['equipesMax'] }} équipes au maximum.
                Victoire 3 points, nul 1 point, défaite 0.
                Les {{ $schemaPoules['parQualifies'] }} premier(s) de chaque poule sont qualifiés :
                tableau final de {{ $schemaPoules['places'] }} équipes ({{ mb_strtolower($schemaPoules['premierTour']) }}).
            </p>
            <ul>
                @foreach ($schemaPoules['poules'] as $poule)
                    <li>{{ $poule['nom'] }} : {{ $poule['equipes'] }} équipes</li>
                @endforeach
            </ul>

            <p>
                En cas d'égalité de points dans une poule ({{ mb_strtolower($criteresPoules['source']) }}) :
                {{ \App\Support\Tournois\Regles::texte($criteresPoules['criteres']) }}.
            </p>

            @if ($schemaPoules['libres'] > 0)
                <h3>Places libres du tableau final</h3>
                <p>{{ $schemaPoules['libres'] }} place(s) à compléter, par {{ $schemaPoules['repechage']->court() }} :
                    {{ $schemaPoules['repechage']->explication() }}</p>
            @endif
        </section>

        <section class="encart">
            <h2>Le tableau final</h2>
            <p>{{ $schemaPoules['croisement']->label() }}. {{ $schemaPoules['croisement']->explication() }}</p>

            @foreach ($schemaPoules['tours'] as $tour)
                <h3>{{ $tour['nom'] }}</h3>
                <ul>
                    @foreach ($tour['matchs'] as $match)
                        <li>{{ $match['libelle'] }} : {{ $match['a'] }} – {{ $match['b'] }}</li>
                    @endforeach
                </ul>
            @endforeach

            <p>{{ $schemaPoules['nbMatchsFinale'] }} match(s) dans le tableau final, jusqu'au champion.</p>
        </section>
    @endif

    @if ($elimination)
        <section class="encart">
            <h2>Le tableau</h2>
            <p>
                Tableau de {{ $elimination['taille'] }} places, premier tour : {{ mb_strtolower($elimination['premier_tour']) }},
                {{ $elimination['matchs'] }} matchs au total.
                @if ($elimination['exemptions'])
                    S'il y a {{ $elimination['equipes'] }} équipes, {{ $elimination['exemptions'] }} tête(s) de série passent directement au 2e tour.
                @endif
            </p>
        </section>
    @endif

    @if ($parcours !== [])
        <section class="encart">
            <h2>Le parcours, tour après tour</h2>
            <ol>
                @foreach ($parcours as $tour)
                    <li>
                        <strong>{{ $tour['nom'] }}</strong> : {{ $tour['equipes'] }} équipes, {{ $tour['matchs'] }} match(s).
                        @if ($tour['note'])
                            {{ $tour['note'] }}
                        @endif
                    </li>
                @endforeach
            </ol>
        </section>
    @endif

    @if ($reglesStandard)
        <section class="encart">
            <h2>Les règles</h2>
            <p>{!! nl2br(e($reglesStandard)) !!}</p>
        </section>
    @endif

    <section class="encart">
        <h2>Départage et fair-play</h2>
        <p>Critères de départage, dans l'ordre : {{ \App\Support\Tournois\Regles::texte($criteresGeneraux) }}.</p>
        <p>
            Barème du fair-play : carton jaune {{ $bareme['jaune'] }} point(s),
            deuxième jaune {{ $bareme['jaune_rouge'] }}, carton rouge direct {{ $bareme['rouge'] }}.
        </p>
        <p>
            Suspensions : un joueur exclu (carton rouge ou deuxième jaune) manque le match suivant de son équipe.
            @if ($tournoi->jaunes_avant_suspension)
                Un joueur qui cumule {{ $tournoi->jaunes_avant_suspension }} cartons jaunes manque aussi le match suivant.
            @endif
        </p>
        <p>Match nul dans un match à élimination : {{ mb_strtolower(\App\Support\Tournois\Regles::NULS[$tournoi->regle_nul ?: 'tirs_au_but'] ?? 'tirs au but') }}.</p>
        @if ($tournoi->score_forfait)
            <p>Une équipe qui déclare forfait perd {{ $tournoi->score_forfait }}-0.</p>
        @endif
    </section>
@endsection
