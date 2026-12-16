{{-- Gabarit provisoire de l'espace public : le design arrivera avec la charte graphique. --}}
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    @stack('meta')
    <title>@yield('titre') · {{ $organisation->nom }}</title>
</head>
<body>
    <header>
        <a href="/">{{ $organisation->nom }}</a>
    </header>
    <main>
        @yield('contenu')
    </main>
</body>
</html>
