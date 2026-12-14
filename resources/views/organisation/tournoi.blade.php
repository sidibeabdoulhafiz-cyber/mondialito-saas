@extends('organisation.layout')

@section('titre', $tournoi->nom)

@section('contenu')
    <h1>{{ $tournoi->nom }}</h1>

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

    @if ($inscriptionsOuvertes)
        <p>Inscriptions ouvertes : {{ $tournoi->placesRestantes() }} place(s) restante(s).</p>
        <p><a href="{{ $lienInscription }}">Inscrire une équipe</a></p>
    @endif

    @if ($poules->isNotEmpty())
        <h2>Poules</h2>
        @foreach ($poules as $poule)
            <h3>{{ $poule->nom }}</h3>
            <ul>
                @forelse ($poule->equipes as $equipe)
                    <li>{{ $equipe->nom }}</li>
                @empty
                    <li>Aucune équipe</li>
                @endforelse
            </ul>
        @endforeach
    @elseif ($equipesInscrites->isNotEmpty())
        <h2>Équipes inscrites</h2>
        <ul>
            @foreach ($equipesInscrites as $equipe)
                <li>{{ $equipe->nom }}@if ($equipe->ville) ({{ $equipe->ville }})@endif</li>
            @endforeach
        </ul>
    @endif
@endsection
