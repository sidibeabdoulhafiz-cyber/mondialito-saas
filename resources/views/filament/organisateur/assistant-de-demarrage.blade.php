<x-filament-widgets::widget>
    <x-filament::section heading="Pour bien démarrer" :description="$faites.' étape(s) faite(s) sur '.count($etapes)">
        <x-slot name="afterHeader">
            <x-filament::button size="sm" color="gray" wire:click="masquer">Masquer</x-filament::button>
        </x-slot>
        <ol style="display: grid; gap: .75rem">
            @foreach ($etapes as $etape)
                <li style="display: flex; gap: .75rem; align-items: center; min-height: 44px">
                    <x-filament::badge :color="$etape['fait'] ? 'success' : 'gray'">{{ $etape['fait'] ? 'Fait' : 'À faire' }}</x-filament::badge>
                    <span style="flex: 1">
                        <strong>{{ $etape['titre'] }}</strong>@if ($etape['facultatif']) (facultatif)@endif<br>
                        <small>{{ $etape['aide'] }}</small>
                    </span>
                    @if (! $etape['fait'] && $etape['lien'])
                        <x-filament::link :href="$etape['lien']">Ouvrir</x-filament::link>
                    @endif
                </li>
            @endforeach
        </ol>
    </x-filament::section>
</x-filament-widgets::widget>
