@extends('organisation.layout')

@section('titre', 'Accueil')

@section('contenu')
    <h1>{{ $organisation->nom }}</h1>

    <h2>Tournois</h2>

    @forelse ($tournois as $tournoi)
        <article>
            <h3><a href="/tournois/{{ $tournoi->slug }}">{{ $tournoi->nom }}</a></h3>
            <p>
                {{ $tournoi->statut->getLabel() }}
                @if ($tournoi->date_debut)
                    · à partir du {{ $tournoi->date_debut->translatedFormat('j F Y') }}
                @endif
                @if ($tournoi->lieu)
                    · {{ $tournoi->lieu }}
                @endif
            </p>
        </article>
    @empty
        <p>Aucun tournoi pour le moment.</p>
    @endforelse
@endsection
