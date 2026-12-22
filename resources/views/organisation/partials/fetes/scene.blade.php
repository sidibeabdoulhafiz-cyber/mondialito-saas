{{-- Scène de Noël posée au-dessus du pied de page : but décoré, ballon, sapin, cadeaux et bonhomme de neige. --}}
<div class="fete-scene noprint" aria-hidden="true">
    <svg class="fete-car" viewBox="0 0 270 142" width="270" height="142">
        {{-- But de football décoré, ballon et cadeaux --}}
        <path d="M20 132V30h230v102" fill="none" stroke="#fff" stroke-width="7" stroke-linejoin="round"/>
        <path d="M20 30 44 46h182l24-16M44 46v86M226 46v86" fill="none" stroke="#cfd6f5" stroke-width="2.5"/>
        <g stroke="#cfd6f5" stroke-width="1.2" opacity=".8">@for ($x = 60; $x <= 210; $x += 16)<path d="M{{ $x }} 46v86"/>@endfor @for ($y = 62; $y <= 126; $y += 16)<path d="M44 {{ $y }}h182"/>@endfor</g>
        <path d="M16 28q24 14 48 0t48 0 48 0 48 0 48 0 18 0" stroke="#1f7a3d" stroke-width="5" fill="none"/>
        @foreach ([28, 50, 72, 94, 116, 138, 160, 182, 204, 226, 248] as $k => $x)<circle class="fete-lampe" cx="{{ $x }}" cy="{{ $k % 2 ? 33 : 32 }}" r="3.4" fill="{{ ['#d62839', '#f5b82e', '#fff'][$k % 3] }}" style="animation-delay:-{{ $k * .35 }}s"/>@endforeach
        <g transform="translate(150 112)"><circle r="18" fill="#fff" stroke="#0b1d33" stroke-width="2"/><path d="M0-7 6.7-2.2 4.1 5.7h-8.2l-2.6-7.9Z" fill="#0b1d33"/><path d="M0-7V-18M6.7-2.2 17-5.6M4.1 5.7l6.4 8.8M-4.1 5.7l-6.4 8.8M-6.7-2.2-17-5.6" stroke="#0b1d33" stroke-width="1.6"/></g>
        <svg x="62" y="96" width="34" height="36" color="#d62839"><use href="#f-cadeau"/></svg>
        <svg x="98" y="104" width="26" height="28" color="#2563eb"><use href="#f-cadeau"/></svg>
        <svg x="186" y="100" width="30" height="32" color="#1f7a3d"><use href="#f-cadeau"/></svg>
    </svg>
    <svg class="fete-sapin" viewBox="0 0 100 140" width="100" height="140">
        <rect x="43" y="116" width="14" height="22" fill="#6b3f1d"/>
        <path d="M50 12 74 48H62l22 32H70l24 38H6l24-38H16l22-32H26Z" fill="#1f7a3d"/><path d="M50 12 74 48H62l22 32H70l24 38H50Z" fill="#14532d" opacity=".45"/>
        <path d="M32 46c10 8 24 6 34-2M22 78c16 10 40 8 54-4M14 112c22 8 52 6 70-6" stroke="#f5b82e" stroke-width="3" fill="none" stroke-linecap="round"/>
        @foreach ([[44, 34, '#d62839'], [60, 58, '#f5b82e'], [36, 64, '#2563eb'], [30, 98, '#d62839'], [54, 92, '#f5b82e'], [72, 100, '#fff']] as $k => [$x, $y, $c])<circle class="fete-lampe" cx="{{ $x }}" cy="{{ $y }}" r="4.5" fill="{{ $c }}" style="animation-delay:-{{ $k * .5 }}s"/>@endforeach
        <path d="m50 0 4 9 9 1-7 6 2 9-8-5-8 5 2-9-7-6 9-1Z" fill="#f5b82e"/>
    </svg>
    <svg class="fete-bonhomme" viewBox="0 0 170 130" width="170" height="130">
        <svg x="0" y="80" width="46" height="48" color="#d62839"><use href="#f-cadeau"/></svg><svg x="46" y="96" width="30" height="32" color="#2563eb"><use href="#f-cadeau"/></svg>
        <path d="M100 82 80 66M146 82l18-18M84 69l-7 0M160 68l7 1" stroke="#6b3f1d" stroke-width="4" stroke-linecap="round"/>
        <g fill="#fff" stroke="#d5e1ee" stroke-width="1.5"><circle cx="123" cy="100" r="29"/><circle cx="123" cy="54" r="21"/></g>
        <path d="M104 68c12 8 27 8 38 0l1 8c-12 7-28 7-39 0Z" fill="#d62839"/><path d="M134 73l9 24-10 3-6-24Z" fill="#b3182a"/>
        <circle cx="116" cy="50" r="2.6" fill="#0b1d33"/><circle cx="131" cy="50" r="2.6" fill="#0b1d33"/><path d="M123 56l17 4-17 3Z" fill="#f5b82e"/>
        <circle cx="122" cy="92" r="2.8" fill="#0b1d33"/><circle cx="122" cy="104" r="2.8" fill="#0b1d33"/>
        <path d="M108 8h30v24h-30Z" fill="#0b1d33"/><path d="M108 24h30v7h-30Z" fill="#f5b82e"/><path d="M99 33h48" stroke="#0b1d33" stroke-width="6" stroke-linecap="round"/>
    </svg>
    <div class="fete-sol"></div>
</div>
