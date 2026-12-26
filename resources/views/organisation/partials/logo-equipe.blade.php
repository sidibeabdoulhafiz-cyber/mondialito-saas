{{-- Écusson d'une équipe, sinon ses initiales ; le cadre vient du thème du tournoi de la page, jamais d'un autre. --}}
@php
    $taille ??= '';
    $cotes = ['' => 28, 'moyen' => 44, 'grand' => 72][$taille];
    $cadre = $taille === '' ? null : ($tournoiDeLaPage ?? null)?->theme?->urlImage('cadre_logo');
    // « AS Belleville » et « AS Bromakoté » : le sigle du début ne distingue pas les équipes.
    $mots = preg_split('/[\s\-]+/u', preg_replace('/^(AS|FC|US|SC|RC|AC|CS|ES|JS|OC|Club|Équipe)\s+(?=\S)/iu', '', trim($equipe?->nom ?? '?')), flags: PREG_SPLIT_NO_EMPTY);
    $initiales = mb_strtoupper(isset($mots[1]) ? mb_substr($mots[0], 0, 1).mb_substr($mots[1], 0, 1) : mb_substr($mots[0] ?? '?', 0, 2));
    $teinte = crc32($equipe?->nom ?? '?') % 6 * 60 + 15;
@endphp
@if ($cadre)<span class="ecusson">@endif
@if ($url = $equipe?->urlImage('logo'))<img class="logo-equipe {{ $taille }}" src="{{ $url }}" alt="" width="{{ $cotes }}" height="{{ $cotes }}" loading="lazy" decoding="async">
@else<span class="logo-equipe {{ $taille }}" data-initiales="{{ $initiales }}" style="background: hsl({{ $teinte }} 65% 90%); color: hsl({{ $teinte }} 70% 24%)" aria-hidden="true"></span>
@endif
@if ($cadre)<img class="cadre-theme" src="{{ $cadre }}" alt="" style="inset: -{{ $tournoiDeLaPage->theme->cadre_marge }}%; width: {{ 100 + 2 * $tournoiDeLaPage->theme->cadre_marge }}%" loading="lazy"></span>@endif
