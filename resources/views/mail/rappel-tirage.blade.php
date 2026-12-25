<x-mail::message>
# Tirage au sort : {{ mb_strtolower($tournoi->compteTirage()) }} !

Bonjour {{ $prenom }},

le tirage au sort de **{{ $tournoi->nom }}** approche. C’est le moment où votre équipe découvre sa poule et ses adversaires.

<x-mail::panel>
**{{ $quand }}**
@if ($tournoi->tirage_lieu)
<br>{{ $tournoi->tirage_lieu }}
@endif
@if ($tournoi->tirage_infos)

{{ $tournoi->tirage_infos }}
@endif
</x-mail::panel>

Présidents, soyez présents ou faites-vous représenter. Les poules seront publiées sur le site juste après le tirage.

<x-mail::button :url="$lien">
Voir le tournoi
</x-mail::button>

L’équipe {{ $organisation->nom }}

@include('mail.partials.mention', ['de' => $organisation])
</x-mail::message>
