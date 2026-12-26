{{-- Score en grand en haut de la feuille de match, lisible au bord du terrain. --}}
<section class="ms-tableau" aria-label="Score">
    <strong class="ms-equipe">{{ $match->equipeDomicile?->nom ?? 'À déterminer' }}</strong>
    <div>
        <b>{{ $match->score() ?? '–' }}</b>
        <span>{{ $match->texteForfait() ?? $match->statut->getLabel() }}</span>
    </div>
    <strong class="ms-equipe">{{ $match->equipeExterieur?->nom ?? 'À déterminer' }}</strong>
</section>
