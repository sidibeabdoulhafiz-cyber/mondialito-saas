{{-- Partenaires du tournoi de la page : les siens et ceux de toute l'organisation, jamais ceux d'un autre tournoi. --}}
@php($partenaires = \App\Models\Partenaire::query()->pourTournoi($tournoiDeLaPage->id)->limit(24)->get())
@if ($partenaires->isNotEmpty())
    <aside class="cadre partenaires" aria-labelledby="partenaires">
        <h2 id="partenaires">Nos partenaires</h2>
        <ul>
            @foreach ($partenaires as $partenaire)
                <li>@if ($partenaire->urlImage('logo'))<img src="{{ $partenaire->urlImage('logo') }}" alt="{{ $partenaire->nom }}" width="140" height="64" loading="lazy" decoding="async">@else<strong>{{ $partenaire->nom }}</strong>@endif</li>
            @endforeach
        </ul>
    </aside>
@endif
