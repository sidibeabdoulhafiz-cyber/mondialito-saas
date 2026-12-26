{{-- Annonces et sponsors de l'emplacement (gabarit provisoire). --}}
@if ($annonces->isNotEmpty())
    <aside aria-label="Partenaires">
        @foreach ($annonces as $annonce)
            <div>
                @if ($annonce->urlImage())<img class="vignette" src="{{ $annonce->urlImage() }}" alt="" width="352" height="198" loading="lazy" decoding="async">@endif
                <strong>{{ $annonce->titre }}</strong>@if ($annonce->annonceur) · {{ $annonce->annonceur }}@endif
                @if ($annonce->texte)<br>{{ $annonce->texte }}@endif
                @if ($annonce->lien)<br><a href="/annonce/{{ $annonce->ulid }}" rel="sponsored noopener" target="_blank">{{ $annonce->libelle_bouton ?: 'Découvrir' }}</a>@endif
            </div>
        @endforeach
    </aside>
@endif
