@extends('organisation.layout')

@php($titre = $match->affiche().($joue ? ' ('.$match->score().')' : ''))

@section('titre', $titre)
@section('description', $titre.' · '.$match->libellePhase().' · '.$tournoi->nom.($match->date_heure ? ', '.$match->date_heure->translatedFormat('j F Y à H\hi') : '').'.')

@push('meta')
    {!! \App\Support\DonneesStructurees::balise([\App\Support\DonneesStructurees::match($match, $tournoi, $organisation), \App\Support\DonneesStructurees::fil([$organisation->nom => '/', $tournoi->nom => '/tournois/'.$tournoi->slug, $match->affiche() => '/tournois/'.$tournoi->slug.'/matchs/'.$match->ulid])]) !!}
@endpush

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

@section('tete')
    <section class="nuit">
        <div class="cadre match">
            <p><a href="/tournois/{{ $tournoi->slug }}">{{ $tournoi->nom }}</a></p>
            <h1 class="masque" @if ($enDirect) data-direct-tournoi="{{ $tournoi->id }}" data-direct-match="{{ $match->ulid }}" @endif>{{ $match->affiche() }}</h1>
            <div class="duel">
                @foreach ([$match->equipeDomicile, null, $match->equipeExterieur] as $equipe)
                    @if ($equipe)
                        <span class="equipe">
                            @include('organisation.partials.logo-equipe', ['taille' => 'grand'])
                            @if ($equipe->club)<a href="/clubs/{{ $equipe->club->slug }}">{{ $equipe->nom }}</a>@else<span>{{ $equipe->nom }}</span>@endif
                        </span>
                    @else
                        <strong class="score" data-score="{{ $match->ulid }}">@if ($joue){{ $match->score() }}@elseif ($symbole = $tournoi->theme?->urlImage('symbole_vs'))<img src="{{ $symbole }}" alt="contre">@else<small>contre</small>@endif</strong>
                    @endif
                @endforeach
            </div>
            <p class="sous-duel"><span @class(['etiquette', 'direct' => $enDirect]) data-etat="{{ $match->ulid }}" data-en-direct="{{ $enDirect ? 1 : 0 }}">{{ $match->texteForfait() ?? $match->statut->getLabel() }}</span></p>
            <p class="repere sous-duel">{{ $match->libellePhase() }}{{ $match->date_heure ? ' · '.ucfirst($match->date_heure->translatedFormat('l j F Y à H\hi')) : ($match->statut->aCommence() ? '' : ' · Date à confirmer') }}@if ($match->terrain){{ ' · '.$match->terrain }}@endif</p>
        </div>
    </section>
@endsection

@section('contenu')
    <article>
        @if ($joue)
            <h2>Faits du match</h2>
            <div class="poules">
            @foreach ([$match->equipeDomicile, $match->equipeExterieur] as $equipe)
                <div>
                @php($cartons = $match->cartons->where('equipe_id', $equipe->id)->sortBy(fn ($carton) => $carton->minute ?? 999))
                <h3>{{ $equipe->nom }}</h3>
                <ul class="liste">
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
                </div>
            @endforeach
            </div>
        @endif

        <ul class="boutons">
            <li><a class="bouton" href="https://wa.me/?text={{ rawurlencode(\App\Support\Filigrane::message($titre.' : '.url()->current(), $organisation)) }}" target="_blank" rel="noopener">Partager sur WhatsApp</a></li>
            @if ($partage)
                <li><a class="bouton clair" href="/visuels/match/{{ $match->ulid }}/affiche.jpg?telecharger=1">Télécharger l’affiche</a></li>
                @if ($match->statut === \App\Enums\StatutRencontre::Termine)
                    <li><a class="bouton clair" href="/visuels/match/{{ $match->ulid }}/resume.pdf">Résumé à imprimer (PDF)</a></li>
                @endif
            @endif
        </ul>
    </article>
    @include('organisation.partials.annonces')
@endsection
