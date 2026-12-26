@extends('organisation.layout')

@section('titre', 'Historique')

@section('tete')
    <section class="nuit bandeau">
        <div class="cadre">
            <h1>Historique</h1>
            <p>Les éditions passées : leurs champions, leurs chiffres et ce qu’il faut en retenir. <a href="/palmares">Voir le palmarès</a></p>
        </div>
    </section>
@endsection

@section('contenu')
    <div class="grille">
    @forelse ($tournois as $tournoi)
        @php
            $chiffresEdition = $chiffres[$tournoi->id];
            $champion = $tournoi->distinctions->firstWhere('type', 'champion');
            $buteurs = $tournoi->distinctions->where('type', 'meilleur_buteur');
        @endphp
        <article>
            <h2>{{ $tournoi->nom }}</h2>
            <p>{{ $tournoi->date_debut?->translatedFormat('F Y') }}@if ($tournoi->lieu){{ ' · '.$tournoi->lieu }}@endif</p>
            @if ($champion?->equipe)
                <p><strong>Champion : {{ $champion->equipe->nom }}</strong></p>
            @endif
            @if ($buteurs->isNotEmpty())
                <p>Meilleur buteur : {{ $buteurs->map(fn ($buteur) => $buteur->laureat().($buteur->valeur ? ' ('.$buteur->valeur.')' : ''))->implode(', ') }}</p>
            @endif
            <p>
                Équipes : {{ $chiffresEdition['equipes'] }} · Matchs : {{ $chiffresEdition['matchs'] }} · Buts : {{ $chiffresEdition['buts'] }}
                @if ($chiffresEdition['moyenne'] !== null){{ ' · Moyenne : '.str_replace('.', ',', (string) $chiffresEdition['moyenne']).' buts par match' }}@endif
            </p>
            <p><a href="/tournois/{{ $tournoi->slug }}">Résultats, classements et tableau</a></p>
        </article>
    @empty
        <p class="rien">L’historique des tournois sera publié ici à la fin de chaque édition.</p>
    @endforelse
    </div>
@endsection
