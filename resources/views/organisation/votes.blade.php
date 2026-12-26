@extends('organisation.layout')

@section('titre', 'Votes')
@section('description', 'Les votes des tournois de '.$organisation->nom.' : meilleur joueur, plus belle équipe…')

@section('contenu')
    <h1>Votes</h1>
    @if ($votes->isEmpty())
        <p>Aucun vote pour le moment.</p>
    @else
        <div class="grille">
            @foreach ($votes as $vote)
            <article>
                @if ($vote->urlImage())<img class="vignette" src="{{ $vote->urlImage() }}" alt="" width="352" height="198" loading="lazy" decoding="async">@endif
                <h2><a href="/votes/{{ $vote->slug }}">{{ $vote->titre }}</a></h2>
                <p>{{ $vote->libelleEtat() }}@if ($vote->tournoi){{ ' · '.$vote->tournoi->nom }}@endif</p>
            </article>
            @endforeach
        </div>
    @endif
@endsection
