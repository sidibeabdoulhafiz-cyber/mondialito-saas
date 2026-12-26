{{-- Carrousel (repris de Mondialito Sports) : se fait glisser au doigt, les repères sont ajoutés par site.js. Il n'avance pas tout seul. --}}
@if ($diapos->isNotEmpty())
    <section class="carrousel" aria-label="{{ $nom ?? 'À la une' }}">
        <ul class="piste" tabindex="0">
            @foreach ($diapos as $diapo)
                @php($affiche = $diapo['match'])
                <li @class(['diapo', 'match' => $affiche])>
                    @if ($diapo['image'])<img class="fond" src="{{ $diapo['image'] }}" alt="" @if ($loop->first) fetchpriority="high" @else loading="lazy" @endif decoding="async"><span class="voile"></span>@endif
                    @if ($diapo['etiquette'])<span @class(['etiquette', 'direct' => $diapo['etiquette'] === 'En direct'])>{{ $diapo['etiquette'] }}</span>@endif
                    @if ($affiche)
                        <div class="duel match">
                            <span class="equipe">@include('organisation.partials.logo-equipe', ['equipe' => $affiche->equipeDomicile, 'taille' => 'grand']){{ $affiche->equipeDomicile?->nom }}</span>
                            <strong class="score" data-score="{{ $affiche->ulid }}">@if ($affiche->score() !== null){{ $affiche->score() }}@elseif ($symbole = ($tournoiDeLaPage ?? null)?->theme?->urlImage('symbole_vs'))<img src="{{ $symbole }}" alt="contre">@else<small>contre</small>@endif</strong>
                            <span class="equipe">@include('organisation.partials.logo-equipe', ['equipe' => $affiche->equipeExterieur, 'taille' => 'grand']){{ $affiche->equipeExterieur?->nom }}</span>
                        </div>
                    @endif
                    @if ($diapo['titre'])<h2>{{ $diapo['titre'] }}</h2>@endif
                    @if ($diapo['texte'])<p class="texte">{{ $diapo['texte'] }}</p>@endif
                    @if ($affiche?->date_heure)<p class="texte">{{ ucfirst($affiche->date_heure->translatedFormat('l j F à H\hi')) }}</p>@endif
                    @if ($diapo['lien'])<a class="bouton accent" href="{{ $diapo['lien'] }}" @if ($affiche) aria-label="{{ $diapo['bouton'] }} {{ $affiche->affiche() }}" @endif>{{ $diapo['bouton'] }}</a>@endif
                </li>
            @endforeach
        </ul>
    </section>
@endif
