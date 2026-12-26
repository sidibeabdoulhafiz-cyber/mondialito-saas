<x-filament-widgets::widget>
    <x-filament::section heading="Matchs en cours et à venir">
        <x-slot name="afterHeader"><x-filament::link :href="$tous">Tous les matchs</x-filament::link></x-slot>
        <ul class="ms-lignes">
            @forelse ($matchs as ['match' => $match, 'lien' => $lien])
                @php($enCours = $match->statut === \App\Enums\StatutRencontre::EnCours)
                <li @class(['ms-direct' => $enCours])>
                    <div class="ms-quand">
                        @if ($enCours)<strong>En direct</strong>@else<strong>{{ $match->date_heure->format('H\hi') }}</strong><span>{{ $match->date_heure->isToday() ? 'Aujourd’hui' : $match->date_heure->translatedFormat('D j M') }}</span>@endif
                    </div>
                    <div class="ms-quoi">
                        <strong>@if ($lien)<a href="{{ $lien }}">{{ $match->affiche() }}</a>@else{{ $match->affiche() }}@endif</strong>
                        <span>{{ $match->tournoi->nom }} · {{ $match->libellePhase() }}</span>
                    </div>
                    @if ($match->score() !== null)<b class="ms-score">{{ $match->score() }}</b>@endif
                </li>
            @empty
                <li class="ms-vide">Aucun match programmé.</li>
            @endforelse
        </ul>
        @if ($aProgrammer)<p class="ms-note"><x-filament::link :href="$tous">{{ $aProgrammer }} match{{ $aProgrammer > 1 ? 's' : '' }} à programmer</x-filament::link></p>@endif
    </x-filament::section>
</x-filament-widgets::widget>
