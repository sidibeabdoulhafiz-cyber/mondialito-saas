@extends('organisation.layout')

@section('titre', $tournoi->nom)
@section('description', \Illuminate\Support\Str::limit($tournoi->description ?: $tournoi->nom.' : matchs, scores, classements et tableau final.', 158, '…'))

@if ($enDirect)
    @push('scripts')
        @vite('resources/js/direct.js')
    @endpush
@endif

@section('contenu')
    @include('organisation.partials.image', ['url' => $tournoi->urlImage('photo_couverture') ?? $tournoi->urlImage('logo')])
    <h1 @if ($enDirect) data-direct-tournoi="{{ $tournoi->id }}" @endif>{{ $tournoi->nom }}</h1>
    @if (\App\Support\Push\AlertesPush::disponibles($organisation))
        <p><button type="button" data-suivre-tournoi="{{ $tournoi->id }}">Suivre ce tournoi (alertes)</button> <small data-suivi-message role="status"></small></p>
    @endif


    <p>{{ $tournoi->statut->getLabel() }}</p>

    <dl>
        @if ($tournoi->date_debut)
            <dt>Dates</dt>
            <dd>
                {{ $tournoi->date_debut->translatedFormat('j F Y') }}
                @if ($tournoi->date_fin)
                    au {{ $tournoi->date_fin->translatedFormat('j F Y') }}
                @endif
            </dd>
        @endif

        @if ($tournoi->lieu)
            <dt>Lieu</dt>
            <dd>{{ $tournoi->lieu }}</dd>
        @endif

        @if ($tournoi->parrain)
            <dt>Parrain</dt>
            <dd>{{ $tournoi->parrain }}</dd>
        @endif

        <dt>Format</dt>
        <dd>{{ $tournoi->format->getLabel() }} · {{ $tournoi->formatDuTableau()->resume() }}</dd>

        <dt>Inscription</dt>
        <dd>{{ $tournoi->montant_inscription > 0 ? number_format($tournoi->montant_inscription, 0, ',', ' ').' F CFA par équipe' : 'Gratuite' }}</dd>
    </dl>

    @if ($tournoi->changementDate())
        <p><strong>{{ $tournoi->changementDate()['texte'] }}</strong></p>
    @endif

    @if ($tournoi->description)
        <p>{{ $tournoi->description }}</p>
    @endif

    <p><a href="/tournois/{{ $tournoi->slug }}/comment-se-joue">Comment se joue le tournoi</a></p>
    @if ($statistiques)
        <p><a href="/tournois/{{ $tournoi->slug }}/statistiques">Statistiques du tournoi</a></p>
    @endif

    @if ($inscriptionsOuvertes)
        @php($places = $tournoi->placesRestantes())
        <p>{{ $places > 0 ? 'Inscriptions ouvertes : '.$places.' place(s) restante(s).' : 'Tournoi complet : une nouvelle équipe entre en liste d’attente.' }}</p>
        <p><a href="{{ $lienInscription }}">{{ $places > 0 ? 'Inscrire une équipe' : 'Rejoindre la liste d’attente' }}</a></p>
    @endif

    @if ($tournoi->champion)
        <p><strong>Champion : {{ $tournoi->champion->nom }}</strong></p>
    @endif

    @if ($billets->isNotEmpty())
        <h2>Billetterie</h2>
        <ul>
            @foreach ($billets as $offre)
                <li>@if ($offre->urlImage())<img class="vignette" src="{{ $offre->urlImage() }}" alt="" width="352" height="198" loading="lazy" decoding="async">@endif<a href="/billets/{{ $offre->ulid }}">{{ $offre->libelle }}</a> · {{ $offre->prixAffiche() }}@if ($offre->match()) · {{ $offre->match() }}@endif</li>
            @endforeach
        </ul>
    @endif

    @if ($votes->isNotEmpty())
        <h2>Votes</h2>
        <ul>
            @foreach ($votes as $vote)
                <li><a href="/votes/{{ $vote->slug }}">{{ $vote->titre }}</a> · {{ $vote->libelleEtat() }}</li>
            @endforeach
        </ul>
    @endif

    @if ($palmares->isNotEmpty())
        <h2>Palmarès</h2>
        <ul>
            @foreach ($palmares as $distinction)
                <li><strong>{{ $distinction->intitule() }}</strong> : {{ $distinction->laureat() }}@if ($distinction->valeur) ({{ $distinction->valeur }})@endif</li>
            @endforeach
        </ul>
    @endif

    @if ($buteurs->isNotEmpty())
        <h2>Meilleurs buteurs</h2>
        <ol>
            @foreach ($buteurs as $ligne)
                <li>@if ($ligne['joueur']->sportif)<a href="/joueurs/{{ $ligne['joueur']->sportif->slug }}">{{ $ligne['joueur']->nomComplet() }}</a>@else{{ $ligne['joueur']->nomComplet() }}@endif{{ ' ('.$ligne['joueur']->equipe->nom.')' }} : {{ $ligne['buts'] }} but{{ $ligne['buts'] > 1 ? 's' : '' }}</li>
            @endforeach
        </ol>
    @endif

    @if ($barrages->isNotEmpty())
        <h2>Barrages</h2>
        <ul>
            @foreach ($barrages as $rencontre)
                <li>
                    @include('organisation.partials.logo-equipe', ['equipe' => $rencontre->equipeDomicile]){{ $rencontre->equipeDomicile->nom }}
                    <strong data-score="{{ $rencontre->ulid }}">{{ $rencontre->score() ?? 'contre' }}</strong>
                    @include('organisation.partials.logo-equipe', ['equipe' => $rencontre->equipeExterieur]){{ $rencontre->equipeExterieur->nom }}
                    · <span data-etat="{{ $rencontre->ulid }}" data-en-direct="{{ $rencontre->statut === \App\Enums\StatutRencontre::EnCours ? 1 : 0 }}">{{ $rencontre->texteForfait() ?? $rencontre->statut->getLabel() }}</span>
                        · <a href="/tournois/{{ $tournoi->slug }}/matchs/{{ $rencontre->ulid }}" aria-label="Fiche du match {{ $rencontre->affiche() }}">Fiche</a>
                    @if ($rencontre->date_heure && ! $rencontre->statut->aCommence())
                        · {{ $rencontre->date_heure->translatedFormat('l j F à H\hi') }}@if ($rencontre->terrain), {{ $rencontre->terrain }}@endif
                    @endif
                </li>
            @endforeach
        </ul>
    @endif

    @if ($tableau->isNotEmpty())
        <h2>Tableau final</h2>
        @foreach ($tableau as $matchs)
            <h3>{{ \App\Support\Tournois\PhaseFinale::nomDuTour($matchs) }}</h3>
            <ul>
                @foreach ($matchs as $rencontre)
                    <li>
                        @if ($rencontre->est_petite_finale)Match pour la 3e place · @endif
                        @include('organisation.partials.logo-equipe', ['equipe' => $rencontre->equipeDomicile]){{ $rencontre->equipeDomicile->nom }}
                        <strong data-score="{{ $rencontre->ulid }}">{{ $rencontre->score() ?? 'contre' }}</strong>
                        @include('organisation.partials.logo-equipe', ['equipe' => $rencontre->equipeExterieur]){{ $rencontre->equipeExterieur->nom }}
                        · <span data-etat="{{ $rencontre->ulid }}" data-en-direct="{{ $rencontre->statut === \App\Enums\StatutRencontre::EnCours ? 1 : 0 }}">{{ $rencontre->texteForfait() ?? $rencontre->statut->getLabel() }}</span>
                        · <a href="/tournois/{{ $tournoi->slug }}/matchs/{{ $rencontre->ulid }}" aria-label="Fiche du match {{ $rencontre->affiche() }}">Fiche</a>
                        @if ($partage)
                            · <a href="/visuels/match/{{ $rencontre->ulid }}/affiche.jpg?telecharger=1">Affiche</a>
                        @endif
                        @if ($rencontre->date_heure && ! $rencontre->statut->aCommence())
                            · {{ $rencontre->date_heure->translatedFormat('l j F à H\hi') }}@if ($rencontre->terrain), {{ $rencontre->terrain }}@endif
                        @endif
                    </li>
                @endforeach
            </ul>
        @endforeach
    @endif

    @if ($poules->isNotEmpty())
        <h2>Poules</h2>
        @foreach ($poules as $poule)
            <h3>{{ $poule->nom }}</h3>
            @if ($classements->has($poule->id))
                <table>
                    <thead>
                        <tr><th scope="col"><abbr title="Rang">#</abbr></th><th scope="col">Équipe</th><th scope="col"><abbr title="Points">Pts</abbr></th><th scope="col"><abbr title="Matchs joués">J</abbr></th><th scope="col"><abbr title="Gagnés">G</abbr></th><th scope="col"><abbr title="Nuls">N</abbr></th><th scope="col"><abbr title="Perdus">P</abbr></th><th scope="col"><abbr title="Différence de buts">Diff.</abbr></th></tr>
                    </thead>
                    <tbody>
                        @foreach ($classements[$poule->id] as $ligne)
                            <tr>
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
                <ul>
                    @forelse ($poule->equipes as $equipe)
                        <li>@include('organisation.partials.logo-equipe', ['equipe' => $equipe])@if ($equipe->club)<a href="/clubs/{{ $equipe->club->slug }}">{{ $equipe->nom }}</a>@else{{ $equipe->nom }}@endif</li>
                    @empty
                        <li>Aucune équipe</li>
                    @endforelse
                </ul>
            @endif
        @endforeach
    @elseif ($equipesInscrites->isNotEmpty())
        <h2>Équipes inscrites</h2>
        <ul>
            @foreach ($equipesInscrites as $equipe)
                <li>@include('organisation.partials.logo-equipe', ['equipe' => $equipe])@if ($equipe->club)<a href="/clubs/{{ $equipe->club->slug }}">{{ $equipe->nom }}</a>@else{{ $equipe->nom }}@endif@if ($equipe->ville) ({{ $equipe->ville }})@endif@if ($equipe->ficheEntraineur){{ ' · entraîneur ' }}<a href="/entraineurs/{{ $equipe->ficheEntraineur->slug }}">{{ $equipe->ficheEntraineur->nom }}</a>@endif</li>
            @endforeach
        </ul>
    @endif

    @if ($rencontres->isNotEmpty())
        <h2>Matchs de poule</h2>
        <p>Calendrier à imprimer ou à partager : <a href="/tournois/{{ $tournoi->slug }}/calendrier-poules.pdf">PDF</a> · <a href="/tournois/{{ $tournoi->slug }}/calendrier-poules.jpg?telecharger=1">image</a></p>
        @foreach ($rencontres as $journee => $matchs)
            <h3>Journée {{ $journee }}</h3>
            <ul>
                @foreach ($matchs as $rencontre)
                    <li>
                        {{ $rencontre->poule?->nom }} · @include('organisation.partials.logo-equipe', ['equipe' => $rencontre->equipeDomicile]){{ $rencontre->equipeDomicile->nom }}
                        <strong data-score="{{ $rencontre->ulid }}">{{ $rencontre->score() ?? 'contre' }}</strong>
                        @include('organisation.partials.logo-equipe', ['equipe' => $rencontre->equipeExterieur]){{ $rencontre->equipeExterieur->nom }}
                        · <span data-etat="{{ $rencontre->ulid }}" data-en-direct="{{ $rencontre->statut === \App\Enums\StatutRencontre::EnCours ? 1 : 0 }}">{{ $rencontre->texteForfait() ?? $rencontre->statut->getLabel() }}</span>
                        · <a href="/tournois/{{ $tournoi->slug }}/matchs/{{ $rencontre->ulid }}" aria-label="Fiche du match {{ $rencontre->affiche() }}">Fiche</a>
                        @if ($rencontre->date_heure && ! $rencontre->statut->aCommence())
                            · {{ $rencontre->date_heure->translatedFormat('l j F à H\hi') }}@if ($rencontre->terrain), {{ $rencontre->terrain }}@endif
                        @endif
                    </li>
                @endforeach
            </ul>
        @endforeach
    @endif
    @include('organisation.partials.annonces')
@endsection
