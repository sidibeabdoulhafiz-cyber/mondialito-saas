{{-- Carte d'un tournoi dans une liste : avec son logo et sa couleur à lui. --}}
@php($teintesDuTournoi = \App\Support\Marque::teintes(\App\Support\Marque::pour($tournoi->organisation, $tournoi)))
<article style="--nuit: {{ $teintesDuTournoi['nuit'] }}; --vif: {{ $teintesDuTournoi['vif'] }}; --accent: {{ $teintesDuTournoi['accent'] }}">
    @if ($tournoi->urlImage('photo_couverture'))
        <img class="vignette" src="{{ $tournoi->urlImage('photo_couverture') }}" alt="" width="352" height="198" loading="lazy" decoding="async">
    @elseif ($tournoi->urlImage('logo'))
        <div class="vignette vide-image"><img src="{{ $tournoi->urlImage('logo') }}" alt="" width="110" height="110" loading="lazy" decoding="async"></div>
    @else
        <div class="vignette vide-image">@include('organisation.partials.icone', ['nom' => 'Tournois'])</div>
    @endif
    <h3><a href="{{ $lien }}">{{ $tournoi->nom }}</a></h3>
    <p><span @class(['etiquette', 'direct' => $tournoi->statut === \App\Enums\StatutTournoi::EnCours])>{{ $tournoi->statut->getLabel() }}</span></p>
    @if ($tournoi->date_debut || $tournoi->lieu)
        <p>{{ $tournoi->date_debut ? 'À partir du '.$tournoi->date_debut->translatedFormat('j F Y') : '' }}{{ $tournoi->date_debut && $tournoi->lieu ? ' · ' : '' }}{{ $tournoi->lieu }}</p>
    @endif
    {{ $suite ?? '' }}
</article>
