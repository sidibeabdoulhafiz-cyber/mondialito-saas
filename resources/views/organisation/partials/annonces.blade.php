{{-- Annonces de l'emplacement : générales et, sur la page d'un tournoi, les siennes seulement. --}}
@if ($annonces->isNotEmpty())
    <aside aria-label="Annonces des partenaires">
        <div class="grille">
            @foreach ($annonces as $annonce)
                <section class="annonce">
                    @if ($annonce->urlImage())<img class="vignette" src="{{ $annonce->urlImage() }}" alt="" width="352" height="198" loading="lazy" decoding="async">@endif
                    <strong>{{ $annonce->titre }}</strong>@if ($annonce->annonceur) · {{ $annonce->annonceur }}@endif
                    @if (! ($tournoiDeLaPage ?? null) && $annonce->tournoi)<p>{{ $annonce->tournoi->nom }}</p>@endif
                    @if ($annonce->texte)<p>{{ $annonce->texte }}</p>@endif
                    @if ($annonce->lien)<a class="bouton" href="/annonce/{{ $annonce->ulid }}" rel="sponsored noopener" target="_blank">{{ $annonce->libelle_bouton ?: 'Découvrir' }}</a>@endif
                </section>
            @endforeach
        </div>
    </aside>
@endif
