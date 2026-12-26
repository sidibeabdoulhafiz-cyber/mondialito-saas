<x-mail::message>
# Une place s’est libérée !

Bonjour {{ $prenom }},

votre équipe **{{ $equipe->nom }}** quitte la liste d’attente de **{{ $equipe->tournoi->nom }}**.

@if ($aPayer)
Payez maintenant les frais d’inscription : votre équipe est inscrite dès que le paiement est confirmé.
@else
L’organisation va maintenant valider votre inscription.
@endif

<x-mail::button :url="$lien">
{{ $aPayer ? 'Payer les frais d’inscription' : 'Voir mon équipe' }}
</x-mail::button>

L’équipe {{ $equipe->organisation->nom }}

@include('mail.partials.mention', ['de' => $equipe->organisation])
</x-mail::message>
