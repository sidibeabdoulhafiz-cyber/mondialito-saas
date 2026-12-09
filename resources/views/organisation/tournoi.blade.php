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

        <dt>Format</dt>
        <dd>{{ $tournoi->format->getLabel() }} · {{ $tournoi->formatDuTableau()->resume() }}</dd>

        <dt>Inscription</dt>
        <dd>{{ $tournoi->montant_inscription > 0 ? number_format($tournoi->montant_inscription, 0, ',', ' ').' F CFA par équipe' : 'Gratuite' }}</dd>
    </dl>

    @if ($tournoi->description)
        <p>{{ $tournoi->description }}</p>
    @endif
@endsection
