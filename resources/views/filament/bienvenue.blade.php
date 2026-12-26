{{-- Haut des tableaux de bord : aplat de la marque et lignes de terrain, comme sur le site public (public/css/espaces.css). --}}
<x-filament-widgets::widget>
    <section class="ms-bienvenue">
        <p>{{ ucfirst(now()->translatedFormat('l j F Y')) }}</p>
        <h2>{{ $titre }}</h2>
        <div class="ms-liens">
            @foreach ($liens as $nom => $lien)
                <a href="{{ $lien }}" @class(['ms-principal' => $loop->first])>{{ $nom }}</a>
            @endforeach
        </div>
    </section>
</x-filament-widgets::widget>
