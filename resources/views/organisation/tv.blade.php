{{-- Mode TV : page autonome, plein écran, sans menu. Un écran à la fois, 12 secondes chacun. --}}
@php
    $charte = \App\Support\Marque::pour($organisation, $tournoiDeLaPage);
    $teintes = \App\Support\Marque::teintes($charte);
    $partenaires = \App\Models\Partenaire::query()->pourTournoi($tournoiDeLaPage->id)->limit(12)->get();
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>Mode TV · {{ $tournoi->nom }}</title>
    @if ($enDirect)
        @vite('resources/js/direct.js')
    @endif
    @if ($police = \App\Support\Marque::police())<link rel="stylesheet" href="{{ $police }}">@endif
    <style>
        :root { --nuit: {{ $teintes['nuit'] }}; --vif: {{ $teintes['vif'] }}; --accent: {{ $teintes['accent'] }}; }
        * { box-sizing: border-box; margin: 0; }
        body { min-height: 100vh; display: flex; flex-direction: column; background: radial-gradient(90% 120% at 50% 0%, var(--vif), var(--nuit) 65%) var(--nuit); color: #fff; font: 600 clamp(1rem, 2.2vw, 2.4rem)/1.35 '{{ config('marque.police.nom') }}', system-ui, sans-serif; }
        header { display: flex; align-items: center; gap: 1em; padding: .6em 1em; border-bottom: .2em solid var(--accent); background: var(--nuit); }
        header img { height: 2em; width: auto; padding: .1em .2em; border-radius: .2em; background: #fff; }
        header h1 { font-size: 1.1em; }
        main { flex: 1; padding: 1em; }
        section h2 { margin-bottom: .6em; font-size: 1.4em; color: var(--accent); }
        [data-ecran][hidden] { display: none; }
        .match { display: grid; grid-template-columns: 1fr auto 1fr; gap: .8em; align-items: center; padding: .4em 0; border-bottom: 1px solid #ffffff2e; }
        .match > :first-child { text-align: right; }
        .match strong { font-size: 1.5em; white-space: nowrap; color: var(--accent); }
        .match small { grid-column: 1 / -1; text-align: center; font-size: .6em; font-weight: 400; color: #ffffffd9; }
        .logo-equipe { display: inline-grid; place-items: center; width: 1.6em; height: 1.6em; object-fit: contain; vertical-align: middle; border-radius: 99px; background: #fff; }
        .logo-equipe[data-initiales]::before { content: attr(data-initiales); font-size: .6em; }
        .partenaires { display: flex; flex-wrap: wrap; gap: .8em; }
        .partenaires p { display: grid; place-items: center; min-width: 6em; padding: .4em .8em; border-radius: .4em; background: #fff; color: #111; }
        .partenaires img { height: 3em; width: auto; }
        table { width: 100%; border-collapse: collapse; }
        th, td { padding: .25em .4em; text-align: center; border-bottom: 1px solid #ffffff2e; }
        th:nth-child(2), td:nth-child(2) { text-align: left; }
        footer { padding: .4em 1em; font-size: .6em; color: #ffffffd9; }
    </style>
</head>
<body>
    <header>
        @if ($logo = \App\Support\Marque::logoDe($charte))<img src="{{ $logo }}" alt="">@endif
        <h1 @if ($enDirect) data-direct-tournoi="{{ $tournoi->id }}" @endif>{{ $tournoi->nom }}</h1>
    </header>
    <main>
        @foreach ($listes as $titre => $matchs)
            <section data-ecran>
                <h2>{{ $titre }}</h2>
                @foreach ($matchs as $rencontre)
                    <div class="match">
                        <span>@include('organisation.partials.logo-equipe', ['equipe' => $rencontre->equipeDomicile]){{ $rencontre->equipeDomicile?->nom }}</span>
                        <strong data-score="{{ $rencontre->ulid }}">{{ $rencontre->score() ?? 'contre' }}</strong>
                        <span>@include('organisation.partials.logo-equipe', ['equipe' => $rencontre->equipeExterieur]){{ $rencontre->equipeExterieur?->nom }}</span>
                        <small>{{ $rencontre->libellePhase() }} · <span data-etat="{{ $rencontre->ulid }}" data-en-direct="{{ $rencontre->statut === \App\Enums\StatutRencontre::EnCours ? 1 : 0 }}">{{ $rencontre->texteForfait() ?? $rencontre->statut->getLabel() }}</span>@if ($rencontre->date_heure && ! $rencontre->statut->aCommence()) · {{ $rencontre->date_heure->translatedFormat('l j F à H\hi') }}@endif{{ $rencontre->terrain ? ' · '.$rencontre->terrain : '' }}</small>
                    </div>
                @endforeach
            </section>
        @endforeach
        @foreach ($classements as $nom => $lignes)
            <section data-ecran>
                <h2>{{ $nom }}</h2>
                <table>
                    <thead><tr><th scope="col"><abbr title="Rang">#</abbr></th><th scope="col">Équipe</th><th scope="col"><abbr title="Points">Pts</abbr></th><th scope="col"><abbr title="Matchs joués">J</abbr></th><th scope="col"><abbr title="Différence de buts">Diff.</abbr></th></tr></thead>
                    <tbody>
                        @foreach ($lignes as $ligne)
                            <tr><td>{{ $ligne['rang'] }}</td><td>@include('organisation.partials.logo-equipe', ['equipe' => $ligne['equipe']]){{ $ligne['equipe']->nom }}</td><td>{{ $ligne['points'] }}</td><td>{{ $ligne['joues'] }}</td><td>{{ sprintf('%+d', $ligne['difference_buts']) }}</td></tr>
                        @endforeach
                    </tbody>
                </table>
            </section>
        @endforeach
        @if ($buteurs->isNotEmpty())
            <section data-ecran>
                <h2>Meilleurs buteurs</h2>
                <table>
                    <thead><tr><th scope="col">Buts</th><th scope="col">Joueur</th></tr></thead>
                    <tbody>
                        @foreach ($buteurs as $ligne)
                            <tr><td>{{ $ligne['buts'] }}</td><td>{{ $ligne['joueur']->nomComplet() }} ({{ $ligne['joueur']->equipe->nom }})</td></tr>
                        @endforeach
                    </tbody>
                </table>
            </section>
        @endif
        @if ($annonces->isNotEmpty() || $partenaires->isNotEmpty())
            <section data-ecran>
                <h2>Nos partenaires</h2>
                <div class="partenaires">
                    @foreach ($partenaires as $partenaire)
                        <p>@if ($partenaire->urlImage('logo'))<img src="{{ $partenaire->urlImage('logo') }}" alt="{{ $partenaire->nom }}">@else{{ $partenaire->nom }}@endif</p>
                    @endforeach
                </div>
                @foreach ($annonces as $annonce)
                    <p>{{ $annonce->titre }}{{ $annonce->annonceur ? ' · '.$annonce->annonceur : '' }}</p>
                @endforeach
            </section>
        @endif
        @if ($listes === [] && $classements->isEmpty())
            <section data-ecran><h2>Les matchs seront bientôt affichés ici.</h2></section>
        @endif
    </main>
    <footer>{{ $organisation->slug }}.{{ config('app.domaine') }}@if ($mention = \App\Support\Filigrane::pour($organisation)) · {{ $mention }}@endif</footer>
    <script nonce="{{ \Illuminate\Support\Facades\Vite::cspNonce() }}">
        const ecrans = [...document.querySelectorAll('[data-ecran]')];
        // La position survit au rechargement de la page (fin d'un match, secours sans direct).
        let position = Number(sessionStorage.getItem('tv') ?? 0) % ecrans.length;
        const montrer = () => {
            ecrans.forEach((ecran, i) => { ecran.hidden = i !== position; });
            sessionStorage.setItem('tv', position);
        };
        montrer();
        setInterval(() => { position = (position + 1) % ecrans.length; montrer(); }, 12000);
        setTimeout(() => location.reload(), 300000);
    </script>
</body>
</html>
