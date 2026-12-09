{{-- Page provisoire : le design arrivera avec la charte graphique. --}}
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $organisation->nom }}</title>
</head>
<body>
    <main>
        <h1>{{ $organisation->nom }}</h1>
    </main>
</body>
</html>
