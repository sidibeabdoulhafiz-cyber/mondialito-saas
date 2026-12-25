@php($lien = fn (string $format): string => \App\Filament\Organisateur\Resources\Affiches\AfficheResource::lien($affiche, $format))
<div style="display:grid;gap:1rem">
    <img src="{{ $lien('portrait') }}?v={{ $affiche->updated_at->timestamp }}" alt="{{ $affiche->type->libelle() }}" style="width:100%;max-width:26rem;margin-inline:auto;border-radius:.75rem">
    <div style="display:flex;flex-wrap:wrap;gap:.5rem;justify-content:center">
        @foreach (\App\Support\Affiches\Studio::LIBELLES as $format => $libelle)
            <x-filament::button tag="a" :href="$lien($format).'?telecharger=1'" icon="heroicon-o-arrow-down-tray" :color="$loop->first ? 'primary' : 'gray'">{{ $libelle }}</x-filament::button>
        @endforeach
        @if ($imprimer)
            <x-filament::button tag="a" :href="$lien('impression').'?telecharger=1'" icon="heroicon-o-printer" color="gray">PDF A4 pour l’imprimeur</x-filament::button>
        @endif
    </div>
</div>
