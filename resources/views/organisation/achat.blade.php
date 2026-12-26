@extends('organisation.layout')

@section('titre', 'Votre achat')

@push('meta')
    <meta name="robots" content="noindex, nofollow">
    @if ($paiement && ($paiement->statut === \App\Enums\StatutPaiement::EnVerification || ($attend && $paiement->session_id && ! $simuler)))
        <meta http-equiv="refresh" content="15">
    @endif
@endpush

@section('tete')
    <section class="nuit bandeau">
        <div class="cadre">
            <h1>{{ $achat->libellePaiement() }}</h1>
        </div>
    </section>
@endsection

@section('contenu')
    <article>
        @if (session('succes'))<p role="status"><strong>{{ session('succes') }}</strong></p>@endif
        @foreach ($errors->all() as $erreur)<p role="alert"><strong>{{ $erreur }}</strong></p>@endforeach

        <dl>
            @if ($achat instanceof \App\Models\CommandeBillet && $achat->reduction > 0)
                <dt>Réduction</dt>
                <dd>{{ \App\Models\Paiement::francs($achat->reduction) }}</dd>
            @endif
            <dt>{{ $attend ? 'À payer, tout compris' : 'Montant' }}</dt>
            <dd><strong>{{ $paiement ? $paiement->montantAffiche() : 'Gratuit' }}</strong></dd>
            @if ($paiement)
                <dt>Référence</dt>
                <dd>{{ $paiement->reference }}</dd>
            @endif
        </dl>

        @if ($paiement?->est_tardif)
            <p>Votre paiement est arrivé après l’annulation. Contactez l’organisation avec cette référence pour être remboursé.</p>
        @elseif ($paiement === null || $paiement->statut === \App\Enums\StatutPaiement::Valide)
            <p><strong>{{ $achat->statut === 'annulee' ? 'Cette commande est annulée.' : $suivi['confirme'] }}</strong></p>
        @elseif ($paiement->statut === \App\Enums\StatutPaiement::EnVerification)
            <p><strong>Reçu envoyé.</strong> L’organisation le compare avec son compte Wave. Vous n’avez rien d’autre à faire.</p>
        @elseif ($attend)
            @if ($paiement->statut === \App\Enums\StatutPaiement::Refuse)<p><strong>Reçu refusé :</strong> {{ $paiement->motif_refus }}</p>@endif
            @if ($motif)
                <p><strong>{{ $motif }}</strong></p>
            @else
                <p>{{ $suivi['attente'] }}</p>
                @if ($wave)
                    <p>1. <a class="bouton" href="{{ $wave }}" target="_blank" rel="noopener noreferrer">Payer avec Wave</a></p>
                    <form method="post" action="/achats/{{ $achat->cle }}/recu" enctype="multipart/form-data">
                        @csrf
                        <p>2. Envoyez votre reçu.</p>
                        <p><label>Capture d’écran du reçu<br><input type="file" name="capture" accept="image/jpeg,image/png,image/webp" required></label></p>
                        <p><label>Numéro de transaction<br><input name="transaction" value="{{ old('transaction') }}" required maxlength="64"></label></p>
                        <p><label>Montant payé (F CFA)<br><input type="number" name="montant" value="{{ old('montant') }}" min="1" required></label></p>
                        <p><button type="submit">Envoyer le reçu</button></p>
                    </form>
                @elseif ($simuler)
                    <p>Paiement de test : aucun argent n’est débité. Choisissez le résultat.</p>
                    <form method="post" action="/achats/{{ $achat->cle }}/simuler">
                        @csrf
                        <p><button type="submit" name="reussi" value="1">Simuler un paiement réussi</button> <button type="submit" name="reussi" value="0">Simuler un échec</button></p>
                    </form>
                @elseif ($ouvert)
                    <p><a href="/achats/{{ $achat->cle }}/payer" class="bouton" rel="nofollow">{{ $paiement->session_id ? 'Rouvrir la page de paiement' : 'Payer maintenant' }}</a></p>
                    @if ($paiement->session_id)<p>Si vous avez déjà payé, la confirmation arrive ici toute seule.</p>@endif
                @else
                    <p>Le paiement en ligne est fermé pour le moment. Contactez l’organisation avec votre référence.</p>
                @endif
            @endif
            <form method="post" action="/achats/{{ $achat->cle }}/annuler">
                @csrf
                <p><button class="clair" type="submit">Annuler l’achat</button></p>
            </form>
        @else
            <p><strong>Cet achat est annulé.</strong></p>
        @endif

        @if ($billets->isNotEmpty())
            <h2>Vos billets</h2>
            <ul class="liste">@foreach ($billets as $billet)<li>{{ $billet->titulaire }} · {{ $billet->numero }}</li>@endforeach</ul>
            <p><a href="/achats/{{ $achat->cle }}/billets" class="bouton">Voir ou imprimer les QR codes</a></p>
        @endif

        <p><small>Gardez l’adresse de cette page : elle ouvre votre achat sans mot de passe. Ne la partagez pas.</small></p>
    </article>
@endsection
