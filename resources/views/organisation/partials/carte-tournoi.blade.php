{{-- Affiche d'un tournoi dans une liste : son nom en grand sur sa couleur à lui, sa photo et son logo s'il en a. --}}
@php($teintesDuTournoi = \App\Support\Marque::teintes(\App\Support\Marque::pour($tournoi->organisation, $tournoi)))
<article class="affiche" style="--nuit: {{ $teintesDuTournoi['nuit'] }}; --vif: {{ $teintesDuTournoi['vif'] }}; --accent: {{ $teintesDuTournoi['accent'] }}">
    <div @class(['panneau', 'fonce' => $tournoi->statut !== \App\Enums\StatutTournoi::EnCours])>
        @if ($photo = $tournoi->urlImage('photo_couverture'))<img class="photo" src="{{ $photo }}" alt="" width="352" height="198" loading="lazy" decoding="async"><span class="voile"></span>@endif
        <p class="haut-panneau">
            <span @class(['etiquette', 'direct' => $tournoi->statut === \App\Enums\StatutTournoi::EnCours])>{{ $tournoi->statut->getLabel() }}</span>
            @if ($ecu = $tournoi->urlImage('logo'))<img class="ecu" src="{{ $ecu }}" alt="" width="56" height="56" loading="lazy" decoding="async">@endif
        </p>
        <h3><a href="{{ $lien }}">{{ $tournoi->nom }}</a></h3>
    </div>
    @if ($tournoi->date_debut || $tournoi->lieu)
        <p>{{ $tournoi->date_debut ? 'À partir du '.$tournoi->date_debut->translatedFormat('j F Y') : '' }}{{ $tournoi->date_debut && $tournoi->lieu ? ' · ' : '' }}{{ $tournoi->lieu }}</p>
    @endif
    {{ $suite ?? '' }}
</article>
