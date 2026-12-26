@extends('organisation.layout')

@section('titre', $vote->titre)

@section('tete')
    <section class="nuit bandeau">
        <div class="cadre">
            <h1>{{ $vote->titre }}</h1>
            <p>
                {{ $vote->libelleEtat() }}
                @if ($vote->tournoi) · <a href="/tournois/{{ $vote->tournoi->slug }}">{{ $vote->tournoi->nom }}</a>@endif
                @if ($vote->fin_at && $vote->etat() !== 'clos') · clôture le {{ $vote->fin_at->translatedFormat('j F à H\hi') }}@endif
            </p>
        </div>
    </section>
@endsection

@section('contenu')
    <article>
        @include('organisation.partials.image', ['url' => $vote->urlImage()])
        @if ($vote->description)
            <p>{{ $vote->description }}</p>
        @endif

        @if ($vote->estOuvert())
            @if (! $vote->estGratuit() && $paiementOuvert)
                <h2>Voter sans créer de compte</h2>
                <p>{{ $vote->regleAffichee() }}</p>
                <form method="post" action="/votes/{{ $vote->slug }}">
                    @csrf
                    @error('vote')<p role="alert"><strong>{{ $message }}</strong></p>@enderror
                    <p><label>Votre candidat<br><select name="candidat" required>
                        <option value="">Choisissez</option>
                        @foreach ($candidats as $candidat)<option value="{{ $candidat->id }}" @selected((int) old('candidat') === $candidat->id)>{{ $candidat->nom }}</option>@endforeach
                    </select></label></p>
                    <p><label>Nombre de voix<br><input type="number" name="voix" value="{{ old('voix', 1) }}" min="1" max="{{ $vote->max_voix_par_achat }}" required></label> @error('voix')<br><small role="alert">{{ $message }}</small>@enderror</p>
                    @include('organisation.partials.coordonnees')
                    <p><button type="submit">Continuer vers le paiement</button></p>
                </form>
                <p><a href="{{ $lienVoter }}">J’ai un compte : voter avec</a></p>
            @else
                <p><a class="bouton" href="{{ $lienVoter }}">Voter</a> ({{ $vote->estGratuit() ? 'une voix par compte' : $vote->regleAffichee() }}, compte créé en une minute)</p>
            @endif
        @endif

        <h2>{{ $resultats !== null ? 'Résultats' : 'Candidats' }}</h2>
        <ol class="liste">
            @if ($resultats !== null)
                @foreach ($resultats as $ligne)
                    <li>@include('organisation.partials.portrait', ['candidat' => $ligne['candidat']]){{ $ligne['candidat']->nom }}@if ($ligne['candidat']->precision) ({{ $ligne['candidat']->precision }})@endif : {{ $ligne['voix'] }} voix, {{ $ligne['part'] }} %</li>
                @endforeach
            @else
                @foreach ($candidats as $candidat)
                    <li>@include('organisation.partials.portrait'){{ $candidat->nom }}@if ($candidat->precision) ({{ $candidat->precision }})@endif</li>
                @endforeach
            @endif
        </ol>
    </article>
@endsection
