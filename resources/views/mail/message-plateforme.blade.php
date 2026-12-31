<x-mail::message>
# {{ $sujet }}

@foreach ($lignes as $ligne)
{{ $ligne }}

@endforeach
@if ($bouton)
<x-mail::button :url="$lien">
{{ $bouton }}
</x-mail::button>
@endif

L’équipe {{ \App\Support\Marque::nom() }}
</x-mail::message>
