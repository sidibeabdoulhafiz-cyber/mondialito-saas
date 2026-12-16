{{-- Gabarit provisoire : le design arrivera avec la charte graphique. --}}
@extends('organisation.layout')

@section('titre', $titre)

@section('contenu')
    <article>
        <h1>{{ $titre }}</h1>
        <p><small>Dernière mise à jour : {{ $majLe }}</small></p>

        {!! $contenu !!}
    </article>
@endsection
