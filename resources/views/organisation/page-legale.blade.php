@extends('organisation.layout')

@section('titre', $titre)

@section('tete')
    <section class="nuit bandeau">
        <div class="cadre">
            <h1>{{ $titre }}</h1>
            <p><small>Dernière mise à jour : {{ $majLe }}</small></p>
        </div>
    </section>
@endsection

@section('contenu')
    <article>
        {!! $contenu !!}
    </article>
@endsection
