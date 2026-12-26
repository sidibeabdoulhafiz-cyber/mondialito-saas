@extends('organisation.layout')

@section('titre', 'Billetterie')
@section('description', 'Les billets en vente pour les tournois de '.$organisation->nom.'.')

@section('tete')
    <section class="nuit bandeau">
        <div class="cadre">
            <h1>Billetterie</h1>
        </div>
    </section>
@endsection

@section('contenu')
    @if ($offres->isEmpty())
        <p class="rien">Aucun billet en vente pour le moment.</p>
    @else
        <div class="grille">
            @foreach ($offres as $offre)
            <article>
                @if ($offre->urlImage())<img class="vignette" src="{{ $offre->urlImage() }}" alt="" width="352" height="198" loading="lazy" decoding="async">@else<div class="vignette vide-image">@include('organisation.partials.icone', ['nom' => 'Billetterie'])</div>@endif
                <h2><a href="/billets/{{ $offre->ulid }}">{{ $offre->libelle }}</a></h2>
                <p>{{ $offre->tournoi->nom }}@if ($offre->match()){{ ' · '.$offre->match() }}@endif · <strong>{{ $offre->prixAffiche() }}</strong></p>
            </article>
            @endforeach
        </div>
    @endif
@endsection
