@extends('organisation.layout')

@section('titre', 'Votes')
@section('description', 'Les votes des tournois de '.$organisation->nom.' : meilleur joueur, plus belle équipe…')

@section('tete')
    <section class="nuit bandeau">
        <div class="cadre">
            <h1>Votes</h1>
        </div>
    </section>
@endsection

@section('contenu')
    @if ($votes->isEmpty())
        <p class="rien">Aucun vote pour le moment.</p>
    @else
        <div class="grille">
            @foreach ($votes as $vote)
            <article>
                @if ($vote->urlImage())<img class="vignette" src="{{ $vote->urlImage() }}" alt="" width="352" height="198" loading="lazy" decoding="async">@else<div class="vignette vide-image">@include('organisation.partials.icone', ['nom' => 'Votes'])</div>@endif
                <h2><a href="/votes/{{ $vote->slug }}">{{ $vote->titre }}</a></h2>
                <p>{{ $vote->libelleEtat() }}@if ($vote->tournoi){{ ' · '.$vote->tournoi->nom }}@endif</p>
            </article>
            @endforeach
        </div>
    @endif
@endsection
