<x-mail::message>
@if ($sorte === 'alerte')
# Nouveau message du site

**{{ $demande->nom }}** ({{ $demande->email }}@if ($demande->telephone), {{ $demande->telephone }}@endif) a écrit, référence {{ $demande->reference }} :

**{{ $demande->sujet }}**

{{ $demande->message }}

Répondez depuis l’espace organisateur, menu « Messages reçus », ou directement à cet e-mail.
@elseif ($sorte === 'accuse')
# Message bien reçu

Bonjour {{ $demande->nom }},

Nous avons bien reçu votre message « {{ $demande->sujet }} ». Sa référence est **{{ $demande->reference }}** : rappelez-la si vous nous recontactez.

Nous vous répondons au plus vite.
@else
Bonjour {{ $demande->nom }},

{{ $reponse }}

<x-mail::panel>
Votre message ({{ $demande->reference }}) : {{ $demande->sujet }}
</x-mail::panel>
@endif

L’équipe {{ $organisation->nom }}

@include('mail.partials.mention', ['de' => $organisation])
</x-mail::message>
