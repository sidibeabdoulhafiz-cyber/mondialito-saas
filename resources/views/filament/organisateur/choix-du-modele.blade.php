@php
    $chemin = $getStatePath();
    $ouverts = collect($modeles)->whereNull('forfait');
    $choisi = (int) $getState() ?: ($ouverts->first()['id'] ?? 0);
@endphp
<x-dynamic-component :component="$getFieldWrapperView()" :field="$field">
    {{-- $choisi suit le serveur ; « vu » permet de regarder un modèle d'un autre forfait sans le choisir. --}}
    <div class="modeles" x-data="{ choix: $wire.{{ $applyStateBindingModifiers("\$entangle('{$chemin}')") }}, vu: {{ $choisi }} }" x-effect="if (choix) vu = Number(choix)">
        <div class="modeles-grand" aria-live="polite">
            @foreach ($modeles as $modele)
                <figure wire:key="grand-{{ $modele['id'] }}" x-show="vu === {{ $modele['id'] }}" @if ($modele['id'] !== $choisi) x-cloak @endif>
                    <img src="{{ $modele['image'] }}" alt="Votre affiche avec le modèle {{ $modele['nom'] }}" width="540" height="675">
                    <figcaption>
                        @if ($modele['forfait'])
                            Modèle compris dans le forfait {{ $modele['forfait'] }}.
                        @elseif ($estUnExemple)
                            Exemple. Votre affiche apparaît ici dès que vous avez choisi son contenu.
                        @else
                            Votre affiche, telle qu’elle sera créée.
                        @endif
                    </figcaption>
                </figure>
            @endforeach
        </div>
        <div class="modeles-choix" role="radiogroup" aria-label="Modèles">
            @foreach ($modeles as $modele)
                <button type="button" wire:key="choix-{{ $modele['id'] }}" class="modele"
                    @if ($modele['forfait'])
                        x-on:click="vu = {{ $modele['id'] }}" aria-label="Voir le modèle {{ $modele['nom'] }}, compris dans le forfait {{ $modele['forfait'] }}"
                    @else
                        role="radio" x-on:click="choix = {{ $modele['id'] }}; vu = {{ $modele['id'] }}" x-bind:aria-checked="Number(choix || {{ $choisi }}) === {{ $modele['id'] }}"
                    @endif
                    x-bind:class="{ 'est-vu': vu === {{ $modele['id'] }} }">
                    <img src="{{ $modele['image'] }}" alt="" width="540" height="675">
                    <span>{{ $modele['nom'] }}</span>
                    @if ($modele['forfait'])
                        <small>{{ $modele['forfait'] }}</small>
                    @endif
                </button>
            @endforeach
        </div>
    </div>
</x-dynamic-component>
