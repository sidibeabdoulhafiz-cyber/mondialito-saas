{{-- Billets d'une commande, un par page A4. QR codes dessinés par le serveur : la page s'imprime sans attendre de script. --}}
@php($charte = \App\Support\Marque::pour($organisation, $offre?->tournoi))
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>Mes billets · {{ $organisation->nom }}</title>
    <style>
        @page { size: A4 portrait; margin: 15mm; }
        * { box-sizing: border-box; }
        body { margin: 0; background: #f3f4f6; color: #111827; font: 16px/1.45 system-ui, Arial, sans-serif; }
        .barre { display: flex; flex-wrap: wrap; align-items: center; justify-content: center; gap: 12px 20px; padding: 14px 16px; background: #fff; border-bottom: 1px solid #d1d5db; }
        .barre p { margin: 0; }
        .barre a { color: inherit; padding: 10px 0; }
        .barre button { min-height: 44px; padding: 0 24px; border: 0; border-radius: 99px; background: #111827; color: #fff; font: inherit; font-weight: 700; cursor: pointer; }
        .billet { width: calc(100% - 24px); max-width: 480px; margin: 20px auto; background: #fff; border: 1px solid #9ca3af; border-top: 10px solid {{ \App\Support\Marque::couleur($charte) }}; border-radius: 16px; overflow: hidden; print-color-adjust: exact; -webkit-print-color-adjust: exact; }
        .haut { padding: 20px 24px 0; }
        .haut img { display: block; height: 40px; width: auto; }
        h1 { margin: 12px 0 4px; font-size: 26px; line-height: 1.15; overflow-wrap: anywhere; }
        .haut p { margin: 4px 0 0; }
        .bas { padding: 20px 24px 24px; text-align: center; }
        .qr { display: block; width: 260px; max-width: 100%; margin: 0 auto; image-rendering: pixelated; }
        dl { display: grid; grid-template-columns: 1fr 1fr; gap: 16px; margin: 16px 0 0; text-align: left; }
        dt { color: #4b5563; font-size: 14px; } dd { margin: 0; font-weight: 700; overflow-wrap: anywhere; }
        .vide { padding: 60px 20px; text-align: center; }
        @media print {
            body { background: #fff; }
            .barre { display: none; }
            .billet { margin: 0 auto; break-inside: avoid; break-after: page; }
            .billet:last-of-type { break-after: auto; }
        }
    </style>
</head>
<body>
    <div class="barre">
        <a href="{{ $retour ?? \App\Filament\Equipe\Pages\MesBillets::getUrl(panel: 'equipe', tenant: $organisation) }}">Retour à mes billets</a>
        @if ($billets->isNotEmpty())
            <p>{{ $billets->count() }} billet{{ $billets->count() > 1 ? 's' : '' }}, un par page</p>
            <button type="button" id="imprimer">Imprimer ou enregistrer en PDF</button>
        @endif
    </div>
    @forelse ($billets as $billet)
        <article class="billet">
            <div class="haut">
                @if ($logo = \App\Support\Marque::logoDe($charte))<img src="{{ $logo }}" alt="{{ $organisation->nom }}">@else<strong>{{ $organisation->nom }}</strong>@endif
                <h1>{{ $offre->libelle }}</h1>
                <p>{{ $offre->tournoi->nom }}</p>
                @if ($offre->match())<p><strong>{{ $offre->match() }}</strong></p>@endif
            </div>
            <div class="bas">
                @if ($qrs[$billet->id])
                    <img class="qr" src="data:image/png;base64,{{ base64_encode($qrs[$billet->id]) }}" alt="QR code du billet {{ $billet->numero }}">
                    <p>Présentez ce QR code à l’entrée. Il ne sert qu’une fois.</p>
                @else
                    <p>Donnez le numéro du billet à l’entrée. Il ne sert qu’une fois.</p>
                @endif
                <dl>
                    <div><dt>Titulaire</dt><dd>{{ $billet->titulaire }}</dd></div>
                    <div><dt>N° du billet</dt><dd>{{ $billet->numero }}</dd></div>
                </dl>
            </div>
            @if ($mention = \App\Support\Filigrane::pour($organisation))<p><small>{{ $mention }}</small></p>@endif
        </article>
    @empty
        <p class="vide">Aucun billet valide dans cette commande.</p>
    @endforelse
    <script nonce="{{ \Illuminate\Support\Facades\Vite::cspNonce() }}">document.getElementById('imprimer')?.addEventListener('click', () => window.print());</script>
</body>
</html>
