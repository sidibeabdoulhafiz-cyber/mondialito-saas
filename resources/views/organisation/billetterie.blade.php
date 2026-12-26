@extends('organisation.layout')

@section('titre', 'Billetterie')
@section('description', 'Les billets en vente pour les tournois de '.$organisation->nom.'.')

@section('contenu')
    <h1>Billetterie</h1>
    @if ($offres->isEmpty())
        <p>Aucun billet en vente pour le moment.</p>
    @else
        <div class="grille">
            @foreach ($offres as $offre)
            <article>
                @if ($offre->urlImage())<img class="vignette" src="{{ $offre->urlImage() }}" alt="" width="352" height="198" loading="lazy" decoding="async">@endif
                <h2><a href="/billets/{{ $offre->ulid }}">{{ $offre->libelle }}</a></h2>
                <p>{{ $offre->tournoi->nom }}@if ($offre->match()){{ ' · '.$offre->match() }}@endif · <strong>{{ $offre->prixAffiche() }}</strong></p>
            </article>
            @endforeach
        </div>
    @endif
@endsection
