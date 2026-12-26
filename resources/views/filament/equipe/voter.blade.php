{{-- Un bouton par candidat : la même action « voter » de la page, avec l'identifiant du candidat. --}}
<div style="display:flex;flex-wrap:wrap;gap:.75rem">
    @foreach ($candidats as $candidat)
        <div style="display:flex;align-items:center;gap:.5rem">
            @if ($photo = $candidat->urlImage('photo'))
                <img src="{{ $photo }}" alt="" width="48" height="48" loading="lazy" style="width:3rem;height:3rem;object-fit:cover;border-radius:.75rem">
            @endif
            {{ ($this->voterAction)(['candidat' => $candidat->id]) }}
        </div>
    @endforeach
</div>
