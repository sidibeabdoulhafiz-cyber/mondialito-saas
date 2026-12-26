<x-mail::message>
# {{ $licences->count() > 1 ? 'Licences activées' : 'Licence activée' }}

Équipe **{{ $licences->first()->equipe->nom }}**, tournoi **{{ $licences->first()->tournoi->nom }}**.

Chaque joueur a **son propre QR code** : l’arbitre ou l’organisation le scanne pour vérifier la licence.

@foreach ($licences as $licence)
- **{{ $licence->joueur->nomComplet() }}** : [licence {{ $licence->numero_licence }}]({{ $liens[$licence->id] }})
@endforeach

Les QR codes sont joints à ce message : vous pouvez envoyer le sien à chaque joueur (WhatsApp, e-mail).

{{ $licences->first()->organisation->nom }}

@include('mail.partials.mention', ['de' => $licences->first()->organisation])
</x-mail::message>
