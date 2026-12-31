<form method="post" action="{{ route('assistance.quitter') }}" role="note" class="ms-assistance">
    @csrf
    <span><strong>Vous aidez {{ $organisation->nom }}</strong> jusqu’à {{ $jusqua->format('H\hi') }}. Chaque modification s’inscrit dans son journal.</span>
    <button type="submit">Quitter cet espace</button>
</form>
