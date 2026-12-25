{{-- Gabarit provisoire : le design arrivera avec la charte graphique. --}}
@extends('organisation.layout')

@section('titre', $offre->libelle)

@section('contenu')
    <article>
        <h1>{{ $offre->libelle }}</h1>
        <p><a href="/tournois/{{ $offre->tournoi->slug }}">{{ $offre->tournoi->nom }}</a>@if ($offre->match()) · {{ $offre->match() }}@endif</p>

        @if ($offre->description)
            <p>{{ $offre->description }}</p>
        @endif

        <dl>
            <dt>Prix{{ $offre->prix > 0 ? ' par billet, tout compris' : '' }}</dt>
            <dd><strong>{{ $offre->prixAffiche() }}</strong></dd>
            @if ($restantes !== null)
                <dt>Places restantes</dt>
                <dd>{{ $restantes }}</dd>
            @endif
            @if ($offre->vente_fin_at)
                <dt>Fin de la vente</dt>
                <dd>{{ $offre->vente_fin_at->translatedFormat('j F Y à H\hi') }}</dd>
            @endif
        </dl>

        @if ($motifFermee)
            <p><strong>{{ $motifFermee }}</strong></p>
        @else
            <p><a href="{{ $lienAchat }}"><strong>{{ $offre->prix > 0 ? 'Acheter des billets' : 'Réserver des billets' }}</strong></a> ({{ $offre->max_par_commande }} au plus par commande, avec un compte créé en une minute)</p>
            <ol>
                <li>Indiquez le nom de chaque personne : chacune a son billet et son QR code.</li>
                @if ($offre->prix > 0)<li>Payez en ligne : vos places sont réservées {{ \App\Models\CommandeBillet::HEURES_RESERVEES }} heures.</li>@endif
                <li>Recevez vos billets par e-mail et dans « Mes billets ».</li>
            </ol>
        @endif
    </article>
@endsection
