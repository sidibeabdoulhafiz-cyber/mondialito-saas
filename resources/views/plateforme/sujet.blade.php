@extends('plateforme.layout')

@section('titre', $page['titre'])
@section('description', $page['court'])

@push('meta')
    {!! \App\Support\DonneesStructurees::balise([\App\Support\DonneesStructurees::fil(['Accueil' => '/', 'Organiser un tournoi' => '/organiser-un-tournoi', $page['titre'] => '/organiser-un-tournoi/'.$sujet])]) !!}
@endpush

@section('contenu')
    <section class="nuit"><div class="cadre">
        <p><a href="/organiser-un-tournoi">Organiser un tournoi</a></p>
        <h1>{{ $page['titre'] }}</h1>
        <p class="repere">{{ $page['intro'] }}</p>
        <p class="boutons"><a class="bouton accent" href="/organisateur/register">Créer mon tournoi</a></p>
    </div></section>
    <div class="page">
        @foreach ($page['points'] as $titre => $texte)
            <section class="encart"><h2>{{ $titre }}</h2><p>{{ $texte }}</p></section>
        @endforeach
        <h2>À voir aussi</h2>
        <div class="grille">
            @foreach ($autres as $adresse => $autre)
                <article><h3><a href="/organiser-un-tournoi/{{ $adresse }}">{{ $autre['titre'] }}</a></h3><p>{{ $autre['court'] }}</p></article>
            @endforeach
        </div>
    </div>
@endsection
