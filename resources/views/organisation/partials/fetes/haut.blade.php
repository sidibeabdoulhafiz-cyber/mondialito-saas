{{-- Décors de fête de l'accueil (repris de Mondialito Sports, réglés dans le profil de l’organisation). Purement décoratifs :
     aucun clic intercepté, invisibles aux lecteurs d'écran, coupés si le visiteur préfère moins de mouvement. --}}
<link rel="stylesheet" href="{{ asset('css/fetes.css') }}?v={{ @filemtime(public_path('css/fetes.css')) }}">
@if ($fete === 'nouvel-an')
{{-- Écran « Bonne année » : montré une fois par visite, fermé au moindre clic. Caché par défaut : sans JavaScript, le site reste accessible. --}}
<div id="fete-ouverture" class="fete-ouverture noprint" role="dialog" aria-modal="true" aria-labelledby="fete-titre" hidden>
    <div class="fete-etoiles" aria-hidden="true"></div>
    @foreach ([[18, 24, 0], [80, 20, .7], [12, 74, 1.3], [86, 72, 1.9], [50, 12, 2.4]] as [$x, $y, $delai])
        <svg class="fete-feu" viewBox="-60 -60 120 120" style="left:{{ $x }}%;top:{{ $y }}%;animation-delay:{{ $delai }}s" aria-hidden="true">
            @for ($a = 0; $a < 360; $a += 30)
                <g transform="rotate({{ $a }})"><path d="M0-20V-46" stroke="{{ $a % 60 ? '#fff' : '#f5b82e' }}" stroke-width="3" stroke-linecap="round"/><circle cy="-54" r="2.6" fill="#ffb07a"/></g>
            @endfor
        </svg>
    @endforeach
    <div class="fete-carte">
        @if ($logo = \App\Support\Marque::logoDe($organisation))<img src="{{ $logo }}" alt="{{ $organisation->nom }}" height="68">@else<p><strong>{{ $organisation->nom }}</strong></p>@endif
        <p class="fete-annee" aria-hidden="true">{{ \App\Support\Fetes::annee() }}</p>
        <h2 id="fete-titre">Bonne et heureuse année {{ \App\Support\Fetes::annee() }}&nbsp;!</h2>
        <p>Merci de faire vivre le sport avec nous. Que cette année soit pleine de beaux matchs.</p>
        <button type="button" class="fete-bouton">Entrer sur le site</button>
    </div>
</div>
<script nonce="{{ \Illuminate\Support\Facades\Vite::cspNonce() }}">
    (function () {
        var o = document.getElementById('fete-ouverture'), cle = 'fete_annee_{{ \App\Support\Fetes::annee() }}';
        try { if (sessionStorage.getItem(cle)) return; } catch (e) {}
        var b = o.querySelector('button'), racine = document.documentElement;
        o.hidden = false; racine.style.overflow = 'hidden'; b.focus({ preventScroll: true });
        function fermer() {
            try { sessionStorage.setItem(cle, '1'); } catch (e) {}
            document.removeEventListener('keydown', touche); racine.style.overflow = ''; o.classList.add('fermee');
            setTimeout(function () { o.remove(); }, 450);
        }
        function touche(e) { if (e.key === 'Escape') fermer(); else if (e.key === 'Tab') { e.preventDefault(); b.focus(); } }
        o.addEventListener('click', fermer); document.addEventListener('keydown', touche);
    })();
</script>
@endif
@if ($fete === 'noel')
    @php
        $noel = now()->month === 12 && now()->day < 25 ? now()->setDate(now()->year, 12, 25)->startOfDay() : null;
    @endphp
    <svg width="0" height="0" style="position:absolute" aria-hidden="true">
        <defs>
            <symbol id="f-flocon" viewBox="-12 -12 24 24"><g stroke="currentColor" stroke-width="1.7" stroke-linecap="round" fill="none">@foreach ([0, 60, 120, 180, 240, 300] as $a)<path transform="rotate({{ $a }})" d="M0 0V-10.500M0-6.500l-3-2.500M0-6.500l3-2.500M0-3.500l-2.2-1.800M0-3.500l2.2-1.8"/>@endforeach</g></symbol>
            <symbol id="f-etoile" viewBox="-10 -10 20 20"><path d="M0-10C1-2 2-1 10 0 2 1 1 2 0 10-1 2-2 1-10 0-2-1-1-2 0-10Z" fill="#f5b82e"/></symbol>
            <symbol id="f-cadeau" viewBox="0 0 40 42"><rect x="3" y="14" width="34" height="27" rx="2" fill="currentColor"/><rect x="1" y="10" width="38" height="8" rx="2" fill="currentColor"/><path d="M3 18h34v3H3Z" fill="#000" opacity=".14"/><path d="M17 10h6v31h-6Z" fill="#f5b82e"/><path d="M20 10C14 0 6 2 9 8c1 2 7 2 11 2Zm0 0c6-10 14-8 11-2-1 2-7 2-11 2Z" fill="none" stroke="#f5b82e" stroke-width="3"/></symbol>
            {{-- Renne au galop, tourné vers la droite --}}
            <symbol id="f-renne" viewBox="0 -26 112 110" overflow="visible">
                <g class="patte p1" fill="none" stroke="#5f3417" stroke-width="5" stroke-linecap="round" stroke-linejoin="round"><path d="M27 48 14 58 17 74"/><path d="M62 50 78 58 90 52"/></g>
                <path d="M18 36c-6-1-9-7-8-11 5 1 9 3 11 6Z" fill="#f3e3d1"/>
                <path d="M17 40c0-10 9-14 21-14 10 0 19 1 26-3 5-3 7-11 10-17l13 5c-1 11-5 22-10 30-4 8-11 12-21 12H31c-9 0-14-5-14-13Z" fill="#8f5526"/>
                <path d="M27 50c8 4 26 5 38 1-6 4-12 5-20 5-8 0-14-1-18-6Z" fill="#c98d56"/>
                <path d="M74 14c4 8 8 10 13 9-2 10-6 17-11 22-3-9-5-19-2-31Z" fill="#f3e3d1"/>
                <path d="M71 1c-6-1-10-4-11-8 6-1 11 1 14 5Z" fill="#8f5526"/>
                <path d="M72 8c0-8 6-12 13-11l16 6c6 2 7 9 1 11l-14 2c-9 2-16-1-16-8Z" fill="#8f5526"/>
                <path d="M94 4c6-1 12 2 12 6 0 5-6 7-12 6Z" fill="#c98d56"/>
                <circle cx="105" cy="7" r="4" fill="#d62839"/><circle cx="87" cy="3" r="2" fill="#24130a"/><circle cx="87.7" cy="2.3" r=".7" fill="#fff"/>
                <path d="M78-2c-5-7-13-7-17-16M68-10l-10 0M73-6c-1-6 0-9-2-14M82-3c-2-8 4-11 4-20M83-12l8-4" fill="none" stroke="#d9b48a" stroke-width="3" stroke-linecap="round"/>
                <g class="patte p2" fill="none" stroke="#7a461f" stroke-width="5.5" stroke-linecap="round" stroke-linejoin="round"><path d="M31 49 24 62 11 68"/><path d="M68 49 76 62 70 75"/></g>
                <path d="M70 21c4 4 9 6 14 6" stroke="#d62839" stroke-width="5" stroke-linecap="round" fill="none"/><circle cx="78" cy="29" r="3" fill="#f5b82e"/>
                <path d="M46 26c-2 9-2 20 1 30" stroke="#d62839" stroke-width="4" fill="none"/>
            </symbol>
        </defs>
    </svg>

    <div class="fete-ciel noprint" aria-hidden="true">
        <div class="fete-guirlande"></div>
        <svg class="fete-attelage" viewBox="0 0 560 150" width="560" height="150">
            {{-- Rênes --}}
            <path d="M150 84C230 96 330 74 530 78" stroke="#8c1322" stroke-width="2.5" fill="none"/>
            <use href="#f-renne" x="196" y="22" width="112" height="110"/><use href="#f-renne" x="312" y="16" width="112" height="110"/><use href="#f-renne" x="428" y="22" width="112" height="110"/>
            {{-- Sacs et cadeaux derrière le Père Noël --}}
            <svg x="16" y="22" width="30" height="32" color="#2563eb"><use href="#f-cadeau"/></svg>
            <svg x="66" y="14" width="28" height="30" color="#1f7a3d"><use href="#f-cadeau"/></svg>
            <path d="M14 88C6 60 18 46 36 44c-4-5-3-9 1-10l11 0c4 1 5 5 1 10 17 3 27 18 19 44Z" fill="#a8703a"/><path d="M35 44c5 3 9 3 14 0" stroke="#f5b82e" stroke-width="4" stroke-linecap="round"/><path d="M26 60c-3 8-3 14-1 22" stroke="#85552a" stroke-width="3" stroke-linecap="round" fill="none"/>
            <path d="M60 90c-5-20 2-33 16-35-3-4-2-8 1-8h9c3 0 4 4 1 8 13 3 20 16 14 35Z" fill="#f5b82e"/><path d="M75 55c4 2 8 2 12 0" stroke="#fff" stroke-width="3.5" stroke-linecap="round"/>
            {{-- Père Noël --}}
            <path d="M98 92c-2-26 6-38 21-38s23 12 21 38Z" fill="#d62839"/><path d="M98 79h42v7H98Z" fill="#24130a"/><rect x="114" y="77" width="11" height="11" rx="2" fill="#f5b82e"/>
            <path d="M130 62 150 80" stroke="#d62839" stroke-width="10" stroke-linecap="round"/><circle cx="152" cy="82" r="5.5" fill="#1f7a3d"/><path d="M143 70l-6 8" stroke="#fff" stroke-width="5" stroke-linecap="round"/>
            <circle cx="122" cy="42" r="13" fill="#7a4a2b"/><path d="M108 43c0 22 9 27 17 26 9-1 14-10 11-25-6 5-20 6-28-1Z" fill="#fff"/><circle cx="127" cy="40" r="1.7" fill="#24130a"/><circle cx="134" cy="44" r="2.6" fill="#a8593a"/><path d="M120 47c5 3 10 3 14 1" stroke="#fff" stroke-width="4" stroke-linecap="round"/>
            <path d="M108 33C104 12 88 14 84 26c8-3 9 2 10 6l14 4 27-3c-1-15-15-24-27-15Z" fill="#d62839"/><path d="M107 34 135 30" stroke="#fff" stroke-width="7" stroke-linecap="round"/><circle cx="85" cy="28" r="5.5" fill="#fff"/>
            {{-- Traîneau --}}
            <path d="M4 74c0 34 12 46 38 46h82c24 0 38-13 36-40-10 12-24 14-42 14H44C22 94 10 88 4 74Z" fill="#b3182a"/><path d="M4 74c6 14 18 20 40 20h74c18 0 32-2 42-14" stroke="#f5b82e" stroke-width="4.5" stroke-linecap="round" fill="none"/>
            <path d="M46 107c8-8 16-8 24 0s16 8 24 0 16-8 24 0" stroke="#f5b82e" stroke-width="2.5" fill="none" stroke-linecap="round"/>
            <path d="M44 120v13M116 120v13" stroke="#c98f1b" stroke-width="5"/><path d="M12 133h134c17 0 26-8 25-20-1-8-11-8-11-1" stroke="#f5b82e" stroke-width="5" stroke-linecap="round" fill="none"/>
        </svg>
        @if ($noel)
            <p class="fete-compte" data-fin="{{ $noel->getTimestamp() }}"><svg width="17" height="18" color="#d62839"><use href="#f-cadeau"/></svg> <span>Noël dans {{ max(1, (int) ceil(now()->diffInDays($noel))) }} j</span></p>
        @else
            <p class="fete-compte"><svg width="17" height="18" color="#d62839"><use href="#f-cadeau"/></svg> <span>{{ now()->day === 25 && now()->month === 12 ? 'Joyeux Noël !' : 'Joyeuses fêtes !' }}</span></p>
        @endif
    </div>
    @if ($noel)
        <script nonce="{{ \Illuminate\Support\Facades\Vite::cspNonce() }}">
            (function () {
                var p = document.querySelector('.fete-compte'), s = p.querySelector('span'), fin = p.dataset.fin * 1000;
                function maj() {
                    var r = Math.floor((fin - Date.now()) / 60000);
                    s.textContent = r < 0 ? 'Joyeux Noël !' : 'Noël dans ' + Math.floor(r / 1440) + ' j ' + String(Math.floor(r / 60) % 24).padStart(2, '0') + ' h ' + String(r % 60).padStart(2, '0') + ' min';
                }
                maj(); setInterval(maj, 20000);
            })();
        </script>
    @endif

    <div class="fete-chute fete-chute-{{ $fete }} noprint" aria-hidden="true">
        @for ($n = 0; $n < 20; $n++)
            {{-- Valeurs réparties sans hasard : même rendu à chaque chargement. --}}
            <i style="left:{{ ($n * 37 + 5) % 100 }}%;--t:{{ $n % 3 ? 13 + ($n * 7) % 12 : 6 }}px;--d:{{ 12 + ($n * 5) % 10 }}s;--r:-{{ ($n * 13) % 22 }}s;--x:{{ (($n * 29) % 90) - 45 }}px">@if ($n % 3)<svg><use href="#f-flocon"/></svg>@endif</i>
        @endfor
        @foreach ([[2.5, 22, 16], [5, 48, 10], [1.5, 71, 12], [96, 30, 12], [93.5, 58, 17], [97.5, 80, 10]] as $k => [$x, $y, $t])
            <svg class="fete-etoile" style="left:{{ $x }}%;top:{{ $y }}%;width:{{ $t }}px;height:{{ $t }}px;animation-delay:-{{ $k * .7 }}s"><use href="#f-etoile"/></svg>
        @endforeach
        @foreach ([[3, 0, '#d62839'], [94, 17, '#1f7a3d']] as [$x, $delai, $couleur])
            <svg class="fete-parachute" viewBox="0 0 60 92" style="left:{{ $x }}%;animation-delay:{{ $delai }}s;color:{{ $couleur }}"><path d="M4 28C6-6 54-6 56 28c-7-6-12-6-17 0-6-6-12-6-18 0-5-6-10-6-17 0Z" fill="currentColor"/><path d="M21 28C20 10 25 2 30 2s10 8 9 26c-6-6-12-6-18 0Z" fill="#fff"/><path d="M4 28 26 60M21 28l7 32M39 28l-7 32M56 28 34 60" stroke="#8ea3bc" stroke-width="1.2" fill="none"/><svg x="16" y="58" width="28" height="30"><use href="#f-cadeau"/></svg></svg>
        @endforeach
    </div>
@else
    <div class="fete-bande noprint" aria-hidden="true">
        <div class="fete-etoiles"></div>
        <p class="fete-mot">Bonne année <b>{{ \App\Support\Fetes::annee() }}</b></p>
        <span class="fete-gerbe g1"></span><span class="fete-gerbe g2"></span><span class="fete-gerbe g3"></span>
    </div>
    <div class="fete-chute fete-chute-{{ $fete }} noprint" aria-hidden="true">
        @for ($n = 0; $n < 12; $n++)
            <i style="left:{{ ($n * 37 + 5) % 100 }}%;--t:{{ 5 + ($n * 7) % 5 }}px;--d:{{ 12 + ($n * 5) % 9 }}s;--r:-{{ ($n * 13) % 20 }}s;--x:{{ (($n * 29) % 90) - 45 }}px"></i>
        @endfor
    </div>
@endif
