<x-mail::message>
# {{ $commande->billets->count() > 1 ? 'Vos billets sont prêts' : 'Votre billet est prêt' }}

**{{ $commande->offre->libelle }}** ({{ $commande->offre->tournoi->nom }})@if ($commande->offre->match()), {{ $commande->offre->match() }}@endif


Chaque personne présente **son propre QR code** à l’entrée. Un QR code ne sert qu’une fois.

@foreach ($commande->billets as $billet)
- **{{ $billet->titulaire }}** : billet {{ $billet->numero }}
@endforeach

Les QR codes sont joints à ce message : vous pouvez les transférer à chaque personne (WhatsApp, e-mail).

<x-mail::button :url="$lien">
Voir ou imprimer mes billets
</x-mail::button>

{{ $commande->organisation->nom }}

@include('mail.partials.mention', ['de' => $commande->organisation])
</x-mail::message>
