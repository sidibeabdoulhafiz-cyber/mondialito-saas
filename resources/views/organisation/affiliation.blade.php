@extends('organisation.layout')

@section('titre', 'Vos ventes d’affilié')

@push('meta')
    <meta name="robots" content="noindex, nofollow">
@endpush

@section('tete')
    <section class="nuit bandeau">
        <div class="cadre">
            <h1>Bonjour {{ $affilie->nom }}</h1>
            <p>Vous gagnez {{ \App\Support\Ventes\Affiliation::taux($affilie) }} de chaque vente faite avec votre lien. {{ $organisation->nom }} vous verse vos gains.</p>
        </div>
    </section>
@endsection

@section('contenu')
    <dl class="chiffres">
        <div><dt>Ventes</dt><dd><strong>{{ $ventes }}</strong></dd></div>
        <div><dt>À recevoir</dt><dd><strong>{{ \App\Models\Paiement::francs($du) }}</strong></dd></div>
        <div><dt>Déjà reçu</dt><dd><strong>{{ \App\Models\Paiement::francs($verse) }}</strong></dd></div>
    </dl>

    @if ($affilie->est_actif)
        <h2>Vos liens à partager</h2>
        <ul class="liste">
            <li>Tout le site : <br>{{ $affilie->lienDePartage() }}</li>
            @foreach ($offres as $offre)
                <li>{{ $offre->libelle }} · {{ $offre->tournoi->nom }} ({{ $offre->prixAffiche() }}) : <br>{{ $affilie->lienDePartage($offre) }}</li>
            @endforeach
        </ul>
    @else
        <p><strong>Votre lien est arrêté.</strong> Vos gains déjà acquis restent affichés ici.</p>
    @endif

    @if ($gains->isNotEmpty())
        <h2>Dernières ventes</h2>
        <table>
            <thead><tr><th scope="col">Le</th><th scope="col">Vente</th><th scope="col">Votre gain</th><th scope="col">État</th></tr></thead>
            <tbody>
                @foreach ($gains as $gain)
                    <tr><td>{{ $gain->created_at->format('d/m/Y') }}</td><td>{{ \App\Models\Paiement::francs($gain->vente) }}</td><td>{{ \App\Models\Paiement::francs($gain->montant) }}</td><td>{{ $statuts[$gain->statut] }}{{ $gain->est_test ? ' (test)' : '' }}</td></tr>
                @endforeach
            </tbody>
        </table>
    @endif
    <p><small>Cette page est personnelle : partagez vos liens ci-dessus, pas son adresse.</small></p>
@endsection
