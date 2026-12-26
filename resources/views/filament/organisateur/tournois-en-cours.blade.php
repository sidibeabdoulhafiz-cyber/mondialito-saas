<x-filament-widgets::widget>
    <x-filament::section heading="Où en sont vos tournois">
        <x-slot name="afterHeader">
            @if ($tous)
                <x-filament::link :href="$tous">Tous les tournois</x-filament::link>
            @endif
        </x-slot>
        <ul class="ms-lignes">
            @forelse ($tournois as ['tournoi' => $tournoi, 'texte' => $texte, 'part' => $part, 'lien' => $lien])
                <li>
                    <div class="ms-quoi">
                        <strong>@if ($lien)<a href="{{ $lien }}">{{ $tournoi->nom }}</a>@else{{ $tournoi->nom }}@endif</strong>
                        <span>{{ $tournoi->statut->getLabel() }} · {{ $texte }}</span>
                        <i class="ms-jauge" aria-hidden="true"><i style="width: {{ $part }}%"></i></i>
                    </div>
                </li>
            @empty
                <li class="ms-vide">Aucun tournoi en préparation.</li>
            @endforelse
        </ul>
    </x-filament::section>
</x-filament-widgets::widget>
