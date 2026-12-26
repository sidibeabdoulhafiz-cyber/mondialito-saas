{{-- Contrôle des billets sans connexion. Page autonome : le téléphone la garde entière. Gros boutons : on s'en sert debout, au soleil, d'une main. --}}
@php($teintes = \App\Support\Marque::teintes($organisation))
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>Contrôle sans connexion · {{ $organisation->nom }}</title>
    <style>
        * { box-sizing: border-box; }
        [hidden] { display: none !important; }
        body { margin: 0; background: #f3f4f6; color: #111827; font: 17px/1.45 system-ui, Arial, sans-serif; }
        main { display: grid; gap: 16px; width: 100%; max-width: 480px; margin: 0 auto; padding: 16px; }
        .tete { margin: -16px -16px 0; padding: 8px 16px 16px; background: {{ $teintes['nuit'] }}; color: #fff; }
        .tete a { color: #fff; }
        h1 { margin: 0; font-size: 24px; line-height: 1.2; }
        h2 { margin: 0 0 8px; font-size: 18px; }
        p { margin: 0; overflow-wrap: anywhere; }
        section { display: grid; gap: 12px; padding: 16px; background: #fff; border: 1px solid #d1d5db; border-radius: 16px; }
        a { color: {{ $teintes['vif'] }}; display: inline-block; padding: 10px 0; }
        button { width: 100%; min-height: 52px; padding: 0 16px; border: 2px solid #374151; border-radius: 14px; background: #fff; color: #111827; font: inherit; font-weight: 700; cursor: pointer; }
        button.principal { min-height: 60px; border-color: {{ $teintes['vif'] }}; background: {{ $teintes['vif'] }}; color: #fff; font-size: 20px; }
        button.valider { min-height: 64px; border-color: #15803d; background: #15803d; color: #fff; font-size: 20px; }
        button:disabled { opacity: .6; }
        :focus-visible { outline: 3px solid {{ $teintes['vif'] }}; outline-offset: 2px; }
        label { font-weight: 700; }
        input { width: 100%; min-height: 52px; padding: 0 12px; border: 2px solid #6b7280; border-radius: 12px; font: inherit; text-transform: uppercase; }
        .ok, .non { display: block; padding: 24px 16px; border: 0; color: #fff; text-align: center; background: #15803d; }
        .non { background: #b91c1c; }
        .ok strong, .non strong { display: block; font-size: 34px; line-height: 1.15; }
        .cadre { overflow: hidden; border-radius: 16px; background: #000; aspect-ratio: 1; }
        video { display: block; width: 100%; height: 100%; object-fit: cover; }
        .nom { font-size: 22px; font-weight: 800; }
        ul { margin: 0; padding-left: 20px; }
    </style>
</head>
<body>
    <main data-controle data-cle="controle:{{ $organisation->id }}:{{ $agent->id }}" data-validite="{{ \App\Support\Billetterie\ControleHorsLigne::VALIDITE_HEURES }}"
        data-liste="{{ route('controle.liste', $organisation, false) }}" data-entrees="{{ route('controle.entrees', $organisation, false) }}" data-fichiers="{{ json_encode($fichiers) }}">
        <div class="tete">
            <a href="{{ \App\Filament\Organisateur\Pages\ControleDesEntrees::getUrl(panel: 'organisateur', tenant: $organisation) }}">Contrôle avec connexion</a>
            <h1>Contrôle sans connexion</h1>
            <p>{{ $organisation->nom }}</p>
        </div>
        @if ($module)
            <section data-resultat role="alert" hidden><strong></strong><p></p></section>
            <section data-billet hidden>
                <p class="nom" data-titulaire></p>
                <p data-offre></p>
                <p><strong data-numero-lu></strong></p>
                <button type="button" class="valider" data-valider>Valider l’entrée</button>
            </section>
            <div data-outils hidden style="display:grid;gap:16px">
                <section data-camera hidden>
                    <div class="cadre"><video data-video playsinline muted autoplay></video></div>
                    <p>Placez le QR code dans le cadre.</p>
                    <button type="button" data-arreter>Arrêter la caméra</button>
                </section>
                <button type="button" class="principal" data-scanner>Scanner un billet</button>
                <p data-erreur-camera role="alert"></p>
                <section>
                    <form data-recherche style="display:grid;gap:12px">
                        <label for="numero">Numéro du billet</label>
                        <input id="numero" data-numero type="text" autocomplete="off" autocapitalize="characters" placeholder="B-7K3P9Q">
                        <button type="submit">Rechercher</button>
                    </form>
                </section>
            </div>
            <section data-verifier hidden>
                <h2>À vérifier</h2>
                <p>Ces billets ont été acceptés sans connexion, mais ils étaient déjà utilisés ou annulés. L’organisation les voit dans son journal.</p>
                <ul data-verifier-liste></ul>
                <button type="button" data-vu>J’ai vu</button>
            </section>
            <section>
                <h2>Liste des billets</h2>
                <p data-etat-liste></p>
                <p data-attente></p>
                <p data-message role="status"></p>
                <button type="button" data-telecharger>Télécharger la liste</button>
                <button type="button" data-envoyer hidden>Envoyer les entrées</button>
                <button type="button" data-effacer hidden>Effacer la liste de ce téléphone</button>
                <p><small>Sans réseau, deux téléphones ne se voient pas : donnez à chaque entrée son contrôleur.</small></p>
            </section>
            <script type="module" src="{{ $module }}" nonce="{{ \Illuminate\Support\Facades\Vite::cspNonce() }}"></script>
        @else
            <p>Le module de contrôle n’est pas installé sur ce serveur.</p>
        @endif
    </main>
</body>
</html>
