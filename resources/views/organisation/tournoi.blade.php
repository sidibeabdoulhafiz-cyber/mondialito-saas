@extends('organisation.layout')

@section('titre', $tournoi->nom)
@section('description', \Illuminate\Support\Str::limit($tournoi->description ?: $tournoi->nom.' : matchs, scores, classements et tableau final.', 158, '…'))

@if ($enDirect)
    @push('scripts')
        @vite('resources/js/direct.js')
    @endpush
@endif

@push('meta')
    @if ($image = $tournoi->urlImage('photo_couverture') ?? $tournoi->urlImage('logo'))<meta property="og:image" content="{{ $image }}">@endif
    {!! \App\Support\DonneesStructurees::balise([\App\Support\DonneesStructurees::tournoi($tournoi, $organisation), \App\Support\DonneesStructurees::fil([$organisation->nom => '/', $tournoi->nom => '/tournois/'.$tournoi->slug])]) !!}
@endpush

@php
    $places = $inscriptionsOuvertes ? $tournoi->placesRestantes() : 0;
    $qualifies = $tournoi->format->aDesPoules() ? (int) $tournoi->qualifies_par_poule : 0;
    $ancres = array_filter([
        'tableau' => $tableau->isNotEmpty() ? 'Tableau final' : null,
        'barrages' => $barrages->isNotEmpty() ? 'Barrages' : null,
        'poules' => $poules->isNotEmpty() ? 'Poules' : null,
        'matchs' => $rencontres->isNotEmpty() ? 'Matchs' : null,
        'equipes' => $poules->isEmpty() && $equipesInscrites->isNotEmpty() ? 'Équipes' : null,
        'buteurs' => $buteurs->isNotEmpty() ? 'Buteurs' : null,
        'palmares' => $palmares->isNotEmpty() ? 'Palmarès' : null,
        'billetterie' => $billets->isNotEmpty() ? 'Billetterie' : null,
        'votes' => $votes->isNotEmpty() ? 'Votes' : null,
        'infos' => 'Informations',
    ]);
@endphp

@section('tete')
    <section class="nuit">
        @if ($couverture = $tournoi->urlImage('photo_couverture'))<img class="fond" src="{{ $couverture }}" alt="" width="1600" height="900" fetchpriority="high" decoding="async"><span class="voile"></span>@endif
        @if ($theme = $tournoi->theme)
            @foreach (['decor_gauche' => 'gauche', 'decor_droite' => 'droite', 'element_tournant' => 'tournant'] as $colonne => $place)
                @if ($theme->urlImage($colonne))<img class="decor {{ $place }}" src="{{ $theme->urlImage($colonne) }}" alt="" decoding="async">@endif
            @endforeach
        @endif
        <div class="cadre">
            <p><span @class(['etiquette', 'direct' => $enDirect])>{{ $tournoi->statut->getLabel() }}</span></p>
            <h1 @if ($enDirect) data-direct-tournoi="{{ $tournoi->id }}" @endif>{{ $tournoi->nom }}</h1>
            @if ($tournoi->date_debut || $tournoi->lieu)
                <p class="repere">{{ $tournoi->date_debut?->translatedFormat('j F Y') }}{{ $tournoi->date_debut && $tournoi->date_fin ? ' au '.$tournoi->date_fin->translatedFormat('j F Y') : '' }}{{ $tournoi->date_debut && $tournoi->lieu ? ' · ' : '' }}{{ $tournoi->lieu }}</p>
            @endif
            @if ($tournoi->changementDate())<p><strong>{{ $tournoi->changementDate()['texte'] }}</strong></p>@endif
            @if ($tournoi->champion)<p><strong>Champion : {{ $tournoi->champion->nom }}</strong></p>@endif
            <div class="boutons">
                @if ($inscriptionsOuvertes)<a class="bouton accent" href="{{ $lienInscription }}">{{ $places > 0 ? 'Inscrire une équipe' : 'Rejoindre la liste d’attente' }}</a>@endif
                @if ($statistiques)<a class="bouton clair" href="/tournois/{{ $tournoi->slug }}/statistiques">Statistiques du tournoi</a>@endif
                <a class="bouton clair" href="/tournois/{{ $tournoi->slug }}/comment-se-joue">Comment se joue le tournoi</a>
                <a class="bouton clair" href="{{ $tournoi->lienWhatsapp() }}" target="_blank" rel="noopener">Partager sur WhatsApp</a>
            </div>
            @if ($inscriptionsOuvertes)<p>{{ $places > 0 ? 'Inscriptions ouvertes : '.$places.' place(s) restante(s).' : 'Tournoi complet : une nouvelle équipe entre en liste d’attente.' }}</p>@endif
        </div>
        @include('organisation.partials.carrousel', ['nom' => 'Matchs à la une'])
    </section>
@endsection

@section('contenu')
    @if (count($ancres) > 1)
        <nav class="onglets" aria-label="Sur cette page">
            @foreach ($ancres as $ancre => $libelle)<a href="#{{ $ancre }}">{{ $libelle }}</a>@endforeach
        </nav>
    @endif

    @if ($tableau->isNotEmpty())
        <section id="tableau">
            <h2>Tableau final</h2>
            @foreach ($tableau as $matchs)
                <h3>{{ \App\Support\Tournois\PhaseFinale::nomDuTour($matchs) }}</h3>
                <ul class="matchs">@foreach ($matchs as $rencontre)@include('organisation.partials.carte-match')@endforeach</ul>
            @endforeach
        </section>
    @endif

    @if ($barrages->isNotEmpty())
        <section id="barrages">
            <h2>Barrages</h2>
            <ul class="matchs">@foreach ($barrages as $rencontre)@include('organisation.partials.carte-match', ['partage' => false])@endforeach</ul>
        </section>
    @endif

    @if ($poules->isNotEmpty())
        <section id="poules">
        <h2>Poules</h2>
        @if ($qualifies && $classements->isNotEmpty())<p><small>Trait de couleur : places qualificatives.</small></p>@endif
        <div class="poules">
        @foreach ($poules as $poule)
            <div>
            <h3>{{ $poule->nom }}</h3>
            @if ($classements->has($poule->id))
                <table class="classement">
                    <thead>
                        <tr><th scope="col"><abbr title="Rang">#</abbr></th><th scope="col">Équipe</th><th scope="col"><abbr title="Points">Pts</abbr></th><th scope="col"><abbr title="Matchs joués">J</abbr></th><th scope="col"><abbr title="Gagnés">G</abbr></th><th scope="col"><abbr title="Nuls">N</abbr></th><th scope="col"><abbr title="Perdus">P</abbr></th><th scope="col"><abbr title="Différence de buts">Diff.</abbr></th></tr>
                    </thead>
                    <tbody>
                        @foreach ($classements[$poule->id] as $ligne)
                            <tr @class(['qualifie' => $ligne['rang'] <= $qualifies])>
                                <td>{{ $ligne['rang'] }}</td>
                                <td>@include('organisation.partials.logo-equipe', ['equipe' => $ligne['equipe']]){{ $ligne['equipe']->nom }}</td>
                                <td>{{ $ligne['points'] }}</td>
                                <td>{{ $ligne['joues'] }}</td>
                                <td>{{ $ligne['victoires'] }}</td>
                                <td>{{ $ligne['nuls'] }}</td>
                                <td>{{ $ligne['defaites'] }}</td>
                                <td>{{ sprintf('%+d', $ligne['difference_buts']) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
                @if (array_filter(array_column($classements[$poule->id], 'explication')))
                    <details>
                        <summary>Pourquoi ce classement ?</summary>
                        <ul>
                            @foreach ($classements[$poule->id] as $ligne)
                                @if ($ligne['explication'])<li>{{ $ligne['equipe']->nom }} : {{ $ligne['explication'] }}</li>@endif
                            @endforeach
                        </ul>
                    </details>
                @endif
            @else
                <ul class="liste">
                    @forelse ($poule->equipes as $equipe)
                        <li>@include('organisation.partials.logo-equipe', ['equipe' => $equipe])@if ($equipe->club)<a href="/clubs/{{ $equipe->club->slug }}">{{ $equipe->nom }}</a>@else{{ $equipe->nom }}@endif</li>
                    @empty
                        <li>Aucune équipe</li>
                    @endforelse
                </ul>
            @endif
            </div>
        @endforeach
        </div>
        </section>
    @elseif ($equipesInscrites->isNotEmpty())
        <h2 id="equipes">Équipes inscrites</h2>
        <ul class="liste">
            @foreach ($equipesInscrites as $equipe)
                <li>@include('organisation.partials.logo-equipe', ['equipe' => $equipe])@if ($equipe->club)<a href="/clubs/{{ $equipe->club->slug }}">{{ $equipe->nom }}</a>@else{{ $equipe->nom }}@endif@if ($equipe->ville) ({{ $equipe->ville }})@endif@if ($equipe->ficheEntraineur){{ ' · entraîneur ' }}<a href="/entraineurs/{{ $equipe->ficheEntraineur->slug }}">{{ $equipe->ficheEntraineur->nom }}</a>@endif</li>
            @endforeach
        </ul>
    @endif

    @if ($rencontres->isNotEmpty())
        <section id="matchs">
            <h2>Matchs de poule</h2>
            <p>Calendrier à imprimer ou à partager : <a href="/tournois/{{ $tournoi->slug }}/calendrier-poules.pdf">PDF</a> · <a href="/tournois/{{ $tournoi->slug }}/calendrier-poules.jpg?telecharger=1">image</a></p>
            @foreach ($rencontres as $journee => $matchs)
                <h3>Journée {{ $journee }}</h3>
                <ul class="matchs">@foreach ($matchs as $rencontre)@include('organisation.partials.carte-match', ['partage' => false])@endforeach</ul>
            @endforeach
        </section>
    @endif

    @if ($buteurs->isNotEmpty())
        <h2 id="buteurs">Meilleurs buteurs</h2>
        <ol class="liste">
            @foreach ($buteurs as $ligne)
                <li>@if ($ligne['joueur']->sportif)<a href="/joueurs/{{ $ligne['joueur']->sportif->slug }}">{{ $ligne['joueur']->nomComplet() }}</a>@else{{ $ligne['joueur']->nomComplet() }}@endif{{ ' ('.$ligne['joueur']->equipe->nom.')' }} : {{ $ligne['buts'] }} but{{ $ligne['buts'] > 1 ? 's' : '' }}</li>
            @endforeach
        </ol>
    @endif

    @if ($palmares->isNotEmpty())
        <h2 id="palmares">Palmarès</h2>
        <ul class="liste">
            @foreach ($palmares as $distinction)
                <li><strong>{{ $distinction->intitule() }}</strong> : {{ $distinction->laureat() }}@if ($distinction->valeur) ({{ $distinction->valeur }})@endif</li>
            @endforeach
        </ul>
    @endif

    @if ($billets->isNotEmpty())
        <h2 id="billetterie">Billetterie</h2>
        <div class="grille">
            @foreach ($billets as $offre)
                <article>
                    @if ($offre->urlImage())<img class="vignette" src="{{ $offre->urlImage() }}" alt="" width="352" height="198" loading="lazy" decoding="async">@endif
                    <h3><a href="/billets/{{ $offre->ulid }}">{{ $offre->libelle }}</a></h3>
                    <p><strong>{{ $offre->prixAffiche() }}</strong>@if ($offre->match()) · {{ $offre->match() }}@endif @if ($offre->tournoi_id !== $tournoi->id) · {{ $offre->tournoi->nom }}@endif</p>
                </article>
            @endforeach
        </div>
    @endif

    @if ($votes->isNotEmpty())
        <h2 id="votes">Votes</h2>
        <ul class="liste">
            @foreach ($votes as $vote)
                <li><a href="/votes/{{ $vote->slug }}">{{ $vote->titre }}</a> · {{ $vote->libelleEtat() }}</li>
            @endforeach
        </ul>
    @endif

    <section id="infos" class="encart">
        <h2>Informations</h2>
        @if ($tournoi->description)<p>{{ $tournoi->description }}</p>@endif
        <dl>
            @if ($tournoi->parrain)
                <dt>Parrain</dt>
                <dd>{{ $tournoi->parrain }}</dd>
            @endif
            <dt>Format</dt>
            <dd>{{ $tournoi->format->getLabel() }} · {{ $tournoi->formatDuTableau()->resume() }}</dd>
            <dt>Inscription</dt>
            <dd>{{ $tournoi->montant_inscription > 0 ? number_format($tournoi->montant_inscription, 0, ',', ' ').' F CFA par équipe' : 'Gratuite' }}</dd>
        </dl>
        @if (\App\Support\Push\AlertesPush::disponibles($organisation))
            <p><button type="button" data-suivre-tournoi="{{ $tournoi->id }}">Suivre ce tournoi (alertes)</button> <small data-suivi-message role="status"></small></p>
        @endif
    </section>
    @include('organisation.partials.annonces')
@endsection
