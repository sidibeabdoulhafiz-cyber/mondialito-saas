@extends('organisation.layout')

@section('titre', 'Licence '.$licence->numero_licence)

@push('meta')
    <meta name="robots" content="noindex, nofollow">
@endpush

@section('tete')
    <section class="nuit bandeau">
        <div class="cadre">
            <p>Licence joueur · {{ $licence->tournoi?->nom }}</p>
            <h1>{{ $joueur?->nomComplet() }}</h1>
            <p>{{ $licence->equipe?->nom }}@if ($joueur?->poste || $joueur?->numero !== null) · {{ collect([$joueur->poste?->getLabel(), $joueur->numero !== null ? 'n° '.$joueur->numero : null])->filter()->implode(' · ') }}@endif</p>
        </div>
    </section>
@endsection

@section('contenu')
    <article>
        @if ($joueur?->photo)
            <img src="{{ Storage::disk('public')->url($joueur->photo) }}" alt="" width="96" height="96">
        @endif
        <p><strong>{{ $valide ? 'Licence valide' : ($licence->statut === \App\Enums\StatutLicence::Suspendue ? 'Licence suspendue' : 'Licence expirée') }}</strong>
            @if ($licence->expire_at) jusqu’au {{ $licence->expire_at->translatedFormat('j M Y') }}@endif</p>

        <dl>
            <dt>N° de licence</dt>
            <dd><strong>{{ $licence->numero_licence }}</strong></dd>
        </dl>

        @if ($qr)
            <img src="{{ $qr }}" alt="QR code de vérification de la licence" width="140" height="140">
        @endif
    </article>

    <p><button type="button" id="imprimer">Imprimer</button></p>
    <script nonce="{{ \Illuminate\Support\Facades\Vite::cspNonce() }}">document.getElementById('imprimer').addEventListener('click', () => window.print());</script>
    <p><small>Scannez le QR code pour vérifier la licence en direct.</small></p>
@endsection
