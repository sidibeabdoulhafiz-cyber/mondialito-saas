{{-- Gabarit provisoire : le design arrivera avec la charte graphique. --}}
@extends('organisation.layout')

@php($titre = $match->affiche().($joue ? ' ('.$match->score().')' : ''))

@section('titre', $titre)
@section('description', $titre.' · '.$match->libellePhase().' · '.$tournoi->nom.($match->date_heure ? ', '.$match->date_heure->translatedFormat('j F Y à H\hi') : '').'.')

@if ($partage)
    @push('meta')
        <meta property="og:title" content="{{ $titre }}">
        <meta property="og:description" content="{{ $match->libellePhase() }} · {{ $tournoi->nom }}">
        <meta property="og:image" content="{{ url('/visuels/match/'.$match->ulid.'/lien.jpg') }}?v={{ substr(md5((string) $match->updated_at.$match->score()), 0, 8) }}">
        <meta property="og:image:width" content="1200">
        <meta property="og:image:height" content="630">
        <meta name="twitter:card" content="summary_large_image">
    @endpush
@endif

@if ($enDirect)
    @push('scripts')
        @vite('resources/js/direct.js')
    @endpush
@endif

@section('contenu')
    <article>
        <p><a href="/tournois/{{ $tournoi->slug }}">{{ $tournoi->nom }}</a></p>
        <h1 @if ($enDirect) data-direct-tournoi="{{ $tournoi->id }}" data-direct-match="{{ $match->ulid }}" @endif>{{ $match->affiche() }}</h1>
        <div class="tableau-score match">
            @foreach ([$match->equipeDomicile, null, $match->equipeExterieur] as $equipe)
                @if ($equipe)
                    <p>
                        @if ($logo = $equipe->urlImage('logo'))<img class="logo-match" src="{{ $logo }}" alt="" width="72" height="72" decoding="async"><br>@endif
                        @if ($equipe->club)<a href="/clubs/{{ $equipe->club->slug }}">{{ $equipe->nom }}</a>@else<span>{{ $equipe->nom }}</span>@endif
                    </p>
                @else
                    <p>
                        <strong class="score" data-score="{{ $match->ulid }}">{{ $joue ? $match->score() : 'contre' }}</strong><br>
                        <span data-etat="{{ $match->ulid }}" data-en-direct="{{ $enDirect ? 1 : 0 }}">{{ $match->texteForfait() ?? $match->statut->getLabel() }}</span>
                    </p>
                @endif
            @endforeach
        </div>
        <p>
            {{ $match->libellePhase() }} ·
            {{ $match->date_heure ? ucfirst($match->date_heure->translatedFormat('l j F Y à H\hi')) : 'Date à confirmer' }}@if ($match->terrain){{ ' · '.$match->terrain }}@endif
        </p>

        @if ($joue)
            <h2>Faits du match</h2>
            @foreach ([$match->equipeDomicile, $match->equipeExterieur] as $equipe)
                @php($cartons = $match->cartons->where('equipe_id', $equipe->id)->sortBy(fn ($carton) => $carton->minute ?? 999))
                <h3>{{ $equipe->nom }}</h3>
                <ul>
                    @foreach ($buteurs[$equipe->id] ?? [] as $ligne)
                        <li>But : {{ $ligne }}</li>
                    @endforeach
                    @foreach ($cartons as $carton)
                        <li>{{ $carton->type->getLabel() }} : {{ $carton->joueur && ! $carton->joueur->inconnu ? $carton->joueur->nomComplet() : 'Joueur inconnu' }}@if ($carton->minute !== null){{ ' '.$carton->minute."'" }}@endif</li>
                    @endforeach
                    @if (empty($buteurs[$equipe->id]) && $cartons->isEmpty())
                        <li>Ni but ni carton</li>
                    @endif
                </ul>
            @endforeach
        @endif

        <ul>
            <li><a href="https://wa.me/?text={{ rawurlencode(\App\Support\Filigrane::message($titre.' : '.url()->current(), $organisation)) }}" target="_blank" rel="noopener">Partager sur WhatsApp</a></li>
            @if ($partage)
                <li><a href="/visuels/match/{{ $match->ulid }}/affiche.jpg?telecharger=1">Télécharger l’affiche</a></li>
                @if ($match->statut === \App\Enums\StatutRencontre::Termine)
                    <li><a href="/visuels/match/{{ $match->ulid }}/resume.pdf">Résumé à imprimer (PDF)</a></li>
                @endif
            @endif
        </ul>
    </article>
@endsection
