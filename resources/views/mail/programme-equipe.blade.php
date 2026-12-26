<x-mail::message>
# {{ $contexte }}

Bonjour, voici le programme de **{{ $equipe->nom }}**.

@if ($matchs->isNotEmpty())
<x-mail::table>
| Rencontre | Date et heure | Terrain |
|:--|:--|:--|
@foreach ($matchs as $m)
| {{ $m->equipeDomicile?->nom ?? 'À déterminer' }} – {{ $m->equipeExterieur?->nom ?? 'À déterminer' }} | {{ $m->date_heure ? ucfirst($m->date_heure->translatedFormat('l j F')).' à '.$m->date_heure->format('H\hi') : 'À programmer' }} | {{ $m->terrain ?: 'À préciser' }} |
@endforeach
</x-mail::table>
@endif

Les horaires peuvent encore changer : le site est toujours à jour.

<x-mail::button :url="$lien">
Voir le calendrier
</x-mail::button>

L’équipe {{ $organisation->nom }}

@include('mail.partials.mention', ['de' => $organisation])
</x-mail::message>
