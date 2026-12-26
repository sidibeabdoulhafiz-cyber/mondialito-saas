{{-- Charte des pages publiques : tout vient de config/marque.php, puis de l'organisation ou du tournoi ($charte). --}}
@php
    $charte ??= null;
    $teintes = \App\Support\Marque::teintes($charte);
@endphp
@if ($police = \App\Support\Marque::police())<link rel="stylesheet" href="{{ $police }}">@endif
<link rel="stylesheet" href="{{ asset('css/site.css') }}?v={{ @filemtime(public_path('css/site.css')) }}">
<meta name="theme-color" content="{{ $teintes['nuit'] }}">
<style>:root { --nuit: {{ $teintes['nuit'] }}; --vif: {{ $teintes['vif'] }}; --accent: {{ $teintes['accent'] }}; --police: '{{ config('marque.police.nom') }}'; --couleur-principale: {{ \App\Support\Marque::couleur($charte) }}; }</style>
@vite('resources/js/site.js')
