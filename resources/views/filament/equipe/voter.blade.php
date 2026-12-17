{{-- Un bouton par candidat : la même action « voter » de la page, avec l'identifiant du candidat. --}}
<div class="flex flex-wrap gap-2">
    @foreach ($candidats as $candidat)
        {{ ($this->voterAction)(['candidat' => $candidat->id]) }}
    @endforeach
</div>
