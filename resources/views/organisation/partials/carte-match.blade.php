{{-- Carte d'un match : phase, équipes, score (mis à jour en direct par direct.js), date et liens. --}}
@php
    $phase = $rencontre->libellePhase();
    $enCours = $rencontre->statut === \App\Enums\StatutRencontre::EnCours;
    $genre = match (true) {
        $phase === 'Finale' => 'finale',
        (bool) $rencontre->est_petite_finale => 'medaille',
        $rencontre->estDuTableau() || $rencontre->estDuBarrage() => 'elimination',
        default => '',
    };
@endphp
<li @class(['carte-match', $genre, 'en-direct' => $enCours])>
    <p class="phase"><strong>{{ $phase }}</strong><span data-etat="{{ $rencontre->ulid }}" data-en-direct="{{ $enCours ? 1 : 0 }}">{{ $rencontre->texteForfait() ?? $rencontre->statut->getLabel() }}</span></p>
    <div class="duel">
        <span class="equipe">@include('organisation.partials.logo-equipe', ['equipe' => $rencontre->equipeDomicile, 'taille' => 'moyen']){{ $rencontre->equipeDomicile?->nom }}</span>
        <strong class="score" data-score="{{ $rencontre->ulid }}">@if ($rencontre->score() !== null){{ $rencontre->score() }}@elseif ($symbole = $tournoi->theme?->urlImage('symbole_vs'))<img src="{{ $symbole }}" alt="contre">@else<small>contre</small>@endif</strong>
        <span class="equipe">@include('organisation.partials.logo-equipe', ['equipe' => $rencontre->equipeExterieur, 'taille' => 'moyen']){{ $rencontre->equipeExterieur?->nom }}</span>
    </div>
    <p class="suite">
        <span>@if ($rencontre->date_heure && ! $rencontre->statut->aCommence()){{ ucfirst($rencontre->date_heure->translatedFormat('l j F à H\hi')) }}@if ($rencontre->terrain), {{ $rencontre->terrain }}@endif @elseif ($rencontre->date_heure){{ $rencontre->date_heure->translatedFormat('j F Y') }}@elseif (! $rencontre->statut->aCommence()) Date à confirmer @endif</span>
        <span><a href="/tournois/{{ $tournoi->slug }}/matchs/{{ $rencontre->ulid }}" aria-label="Fiche du match {{ $rencontre->affiche() }}">Fiche</a>@if ($partage ?? false)<a href="/visuels/match/{{ $rencontre->ulid }}/affiche.jpg?telecharger=1">Affiche</a>@endif</span>
    </p>
</li>
