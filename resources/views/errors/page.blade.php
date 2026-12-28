{{-- Page d'erreur : aux couleurs de la plateforme, sans base de données ni script, pour s'afficher même en cas de panne. --}}
@php($teintes = rescue(fn () => \App\Support\Marque::teintes(), ['nuit' => '#000a66', 'vif' => '#0a00ff', 'accent' => '#ffff00'], false))
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>{{ $titre }}</title>
    <link rel="stylesheet" href="{{ asset('css/barlow.css') }}">
    <style>
        body { margin: 0; min-height: 100vh; display: grid; align-items: center; overflow: hidden; background: {{ $teintes['vif'] }}; color: #fff; font: 400 1.0625rem/1.5 Barlow, system-ui, sans-serif; }
        body::before { content: ''; position: fixed; z-index: -1; left: 60%; top: 50%; width: 32rem; aspect-ratio: 1; translate: -50% -50%; border: 3px solid rgb(255 255 255 / .25); border-radius: 50%; }
        main { max-width: 34rem; padding: 2rem 1.25rem; margin-inline: auto; width: 100%; box-sizing: border-box; }
        .code { display: inline-block; margin: 0; padding: .1em .35em; border-radius: 6px; background: {{ $teintes['nuit'] }}; color: {{ $teintes['accent'] }}; font-size: 3.5rem; font-weight: 800; line-height: 1.1; }
        h1 { margin: 1.25rem 0 .5rem; font-size: 2rem; font-weight: 800; line-height: 1.1; }
        a { display: inline-block; margin-top: 1rem; padding: .75rem 1.25rem; border-radius: 6px; background: #fff; color: {{ $teintes['nuit'] }}; font-weight: 700; text-decoration: none; }
        a:focus-visible { outline: 3px solid #fff; outline-offset: 3px; }
    </style>
</head>
<body>
    <main>
        <p class="code">{{ $code }}</p>
        <h1>{{ $titre }}</h1>
        <p>{{ $texte }}</p>
        @if ($code !== 503)
            <a href="{{ $code === 419 ? url()->previous('/') : '/' }}">{{ $code === 419 ? 'Recharger' : 'Retour à l’accueil' }}</a>
        @endif
    </main>
</body>
</html>
