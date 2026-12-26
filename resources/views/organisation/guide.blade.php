{{-- Gabarit provisoire : le design arrivera avec la charte graphique. --}}
@extends('organisation.layout')

@section('titre', 'Guide d’utilisation')
@section('description', 'Suivre un match, prendre un billet, voter, inscrire son équipe : le guide pas à pas de '.$organisation->nom.'.')

@section('contenu')
    <h1>Guide d’utilisation</h1>
    <nav aria-label="Sommaire">
        <ul>
            @foreach ($chapitres as $cle => $chapitre)
                <li><a href="#{{ $cle }}">{{ $chapitre['titre'] }}</a></li>
            @endforeach
        </ul>
    </nav>
    @foreach ($chapitres as $cle => $chapitre)
        <section id="{{ $cle }}">
            <h2>{{ $chapitre['titre'] }}</h2>
            <p>{{ $chapitre['intro'] }}</p>
            <ol>
                @foreach ($chapitre['etapes'] as [$titre, $texte])
                    <li><strong>{{ $titre }}</strong><br>{{ $texte }}</li>
                @endforeach
            </ol>
            @isset($chapitre['astuce'])<p><small>Astuce : {{ $chapitre['astuce'] }}</small></p>@endisset
        </section>
    @endforeach
    <p><a href="{{ $lienEspace }}">Ouvrir l’espace équipe</a></p>
@endsection
