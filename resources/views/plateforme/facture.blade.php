{{-- Gabarit provisoire : le design arrivera avec la charte graphique. --}}
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>Facture {{ $facture->numero }} · {{ \App\Support\Marque::nom() }}</title>
    @if ($favicon = \App\Support\Marque::favicon())<link rel="icon" href="{{ $favicon }}">@endif
    @include('organisation.partials.base')
    <style>@media print { .ecran { display: none } } td.montant, th.montant { text-align: right; white-space: nowrap }</style>
</head>
<body>
    <header><strong>{{ config('facturation.emetteur') }}</strong>@if (config('facturation.adresse'))<br>{{ config('facturation.adresse') }}@endif</header>
    <main id="contenu" tabindex="-1">
        <h1>Facture {{ $facture->numero }}</h1>
        <p>
            {{ $facture->organisation->nom }}<br>
            Émise le {{ $facture->created_at->translatedFormat('j F Y') }}, à payer avant le {{ $facture->echeance->translatedFormat('j F Y') }}<br>
            <strong>{{ $facture->libelleStatut() }}</strong>@if ($facture->payee_at) le {{ $facture->payee_at->translatedFormat('j F Y') }}@endif
        </p>
        @if (session('succes'))<p role="status"><strong>{{ session('succes') }}</strong></p>@endif
        <table>
            <thead><tr><th scope="col">Désignation</th><th scope="col" class="montant">Montant</th></tr></thead>
            <tbody>
                @foreach ($lignes as $ligne)
                    <tr><td>{{ $ligne->libelle }}</td><td class="montant">{{ \App\Models\Paiement::francs($ligne->montant) }}</td></tr>
                @endforeach
                <tr><th scope="row">Total</th><td class="montant"><strong>{{ \App\Models\Paiement::francs($facture->total) }}</strong></td></tr>
            </tbody>
        </table>
        @if ($peutDeclarer)
            <section class="ecran">
                <h2>Payer cette facture</h2>
                @if ($lienWave)
                    <p><a href="{{ $lienWave }}" target="_blank" rel="noopener">Payer {{ \App\Models\Paiement::francs($facture->total) }} avec Wave</a></p>
                @else
                    <p>Contactez-nous pour connaître le compte Mobile Money où payer, avec le numéro {{ $facture->numero }}.</p>
                @endif
                <form method="post" action="{{ route('facture.declarer', $facture->ulid) }}">
                    @csrf
                    <label>Une fois payé, le numéro de transaction de votre reçu
                        <input type="text" name="transaction" required maxlength="64" autocomplete="off" value="{{ old('transaction') }}" @error('transaction') aria-invalid="true" aria-describedby="erreur" @enderror>
                    </label>
                    @error('transaction')<p id="erreur" role="alert">{{ $message }}</p>@enderror
                    <button type="submit">J’ai payé</button>
                </form>
            </section>
        @endif
    </main>
</body>
</html>
