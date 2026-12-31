<x-filament-panels::page>
    <nav class="galerie-types" aria-label="Type d’affiche">
        @foreach ($types as $valeur => $libelle)
            <button type="button" wire:click="$set('type', '{{ $valeur }}')" @if ($valeur === $actuel) aria-current="true" @endif>{{ $libelle }}</button>
        @endforeach
    </nav>
    <div class="galerie" wire:loading.class="attend">
        @foreach ($modeles as $modele)
            <article wire:key="{{ $actuel }}-{{ $modele['id'] }}">
                <img src="{{ $modele['image'] }}" alt="Exemple : {{ $types[$actuel] }}, modèle {{ $modele['nom'] }}" width="540" height="675" loading="lazy">
                <h2>{{ $modele['nom'] }}</h2>
                @if (! $modele['forfait'])
                    <x-filament::button tag="a" :href="$this->utiliser($modele['id'])">Utiliser ce modèle</x-filament::button>
                @elseif ($abonnement)
                    <x-filament::button tag="a" :href="$abonnement" color="gray" icon="heroicon-o-lock-closed">Avec le forfait {{ $modele['forfait'] }}</x-filament::button>
                @else
                    <p>Compris dans le forfait {{ $modele['forfait'] }}.</p>
                @endif
            </article>
        @endforeach
    </div>
</x-filament-panels::page>
