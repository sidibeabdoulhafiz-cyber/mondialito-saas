<x-mail::message>
# {{ $sujet }}

@foreach ($lignes as $ligne)
{{ $ligne }}

@endforeach
<x-mail::button :url="$lien">
{{ $bouton }}
</x-mail::button>

L’équipe {{ \App\Support\Marque::nom() }}
</x-mail::message>
