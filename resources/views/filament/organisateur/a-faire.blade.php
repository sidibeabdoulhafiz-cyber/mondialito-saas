{{-- Une seule bande de chiffres, ce qui attend une réponse est marqué. --}}
<x-filament-widgets::widget wire:poll.60s="">
    <ul class="ms-chiffres">
        @foreach ($chiffres as $chiffre)
            <li @class(['ms-attend' => in_array($chiffre->getColor(), ['warning', 'danger'], true)])>
                <a href="{{ $chiffre->getUrl() }}"><span>{{ $chiffre->getLabel() }}</span><strong>{{ $chiffre->getValue() }}</strong><small>{{ $chiffre->getDescription() }}</small></a>
            </li>
        @endforeach
    </ul>
</x-filament-widgets::widget>
