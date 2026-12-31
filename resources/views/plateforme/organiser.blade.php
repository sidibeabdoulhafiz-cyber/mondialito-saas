@extends('plateforme.layout')

@section('titre', 'Organiser un tournoi de football')
@section('description', 'Inscriptions, poules, calendrier, scores en direct et affiches : tout pour organiser un tournoi de football depuis un téléphone.')

@push('meta')
    {!! \App\Support\DonneesStructurees::balise([\App\Support\DonneesStructurees::fil(['Accueil' => '/', 'Organiser un tournoi' => '/organiser-un-tournoi'])]) !!}
@endpush

@section('contenu')
    <section class="nuit"><div class="cadre">
        <h1>Organiser un tournoi de football</h1>
        <p class="repere">Des inscriptions à la finale, depuis un téléphone.</p>
        <p class="boutons"><a class="bouton accent" href="/organisateur/register">Créer mon tournoi</a><a class="bouton clair" href="/#forfaits">Voir les forfaits</a></p>
    </div></section>
    <div class="page">
        <div class="grille deux">
            @foreach ($pages as $adresse => $page)
                <article>
                    <h2><a href="/organiser-un-tournoi/{{ $adresse }}">{{ $page['titre'] }}</a></h2>
                    <p>{{ $page['court'] }}</p>
                </article>
            @endforeach
        </div>
    </div>
@endsection
