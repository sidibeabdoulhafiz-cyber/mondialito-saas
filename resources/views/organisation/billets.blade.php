@extends('organisation.layout')

@section('titre', $offre->libelle)

@section('tete')
    <section class="nuit bandeau">
        <div class="cadre">
            <h1>{{ $offre->libelle }}</h1>
            <p><a href="/tournois/{{ $offre->tournoi->slug }}">{{ $offre->tournoi->nom }}</a>@if ($offre->match()) · {{ $offre->match() }}@endif</p>
        </div>
    </section>
@endsection

@section('contenu')
    <article>
        @include('organisation.partials.image', ['url' => $offre->urlImage()])
        @if ($offre->description)
            <p>{{ $offre->description }}</p>
        @endif

        <dl>
            <dt>Prix{{ $offre->prix > 0 ? ' par billet, tout compris' : '' }}</dt>
            <dd><strong>{{ $offre->prixAffiche() }}</strong></dd>
            @if ($restantes !== null)
                <dt>Places restantes</dt>
                <dd>{{ $restantes }}</dd>
            @endif
            @if ($offre->vente_fin_at)
                <dt>Fin de la vente</dt>
                <dd>{{ $offre->vente_fin_at->translatedFormat('j F Y à H\hi') }}</dd>
            @endif
        </dl>

        @if ($motifFermee)
            <p><strong>{{ $motifFermee }}</strong></p>
        @else
            @php($maximum = min($offre->max_par_commande, $restantes ?? $offre->max_par_commande))
            <h2>{{ $offre->prix > 0 ? 'Acheter' : 'Réserver' }} sans créer de compte</h2>
            <form method="post" action="/billets/{{ $offre->ulid }}">
                @csrf
                <p><label>Nombre de billets<br><select name="quantite" id="quantite">
                    @foreach (range(1, $maximum) as $nombre)<option @selected((int) old('quantite', 1) === $nombre)>{{ $nombre }}</option>@endforeach
                </select></label> @error('quantite')<br><small role="alert">{{ $message }}</small>@enderror</p>
                @include('organisation.partials.coordonnees')
                @if ($maximum > 1)
                    <details id="autres">
                        <summary>Mettre un nom sur chaque billet (facultatif)</summary>
                        @foreach (range(1, $maximum - 1) as $i)
                            <p data-billet="{{ $i + 1 }}"><label>Billet {{ $i + 1 }}<br><input name="titulaires[{{ $i }}]" value="{{ old('titulaires.'.$i) }}" maxlength="120" placeholder="Prénom et nom"></label></p>
                        @endforeach
                    </details>
                @endif
                @error('titulaires')<p><small role="alert">{{ $message }}</small></p>@enderror
                @if ($offre->prix > 0)
                    <p><label>Code de réduction (facultatif)<br><input name="code" value="{{ old('code') }}" maxlength="30" autocomplete="off" @error('code') aria-invalid="true" aria-describedby="erreur-code" @enderror></label> @error('code')<br><small id="erreur-code">{{ $message }}</small>@enderror</p>
                    <p>Total : <strong id="total" data-prix="{{ $offre->prix }}">{{ $offre->prixAffiche() }}</strong></p>
                @endif
                <p><button type="submit">{{ $offre->prix > 0 ? 'Continuer vers le paiement' : 'Réserver' }}</button></p>
            </form>
            <p>Vos billets arrivent par e-mail, avec un QR code par personne.</p>
            <p><a href="{{ $lienAchat }}">J’ai un compte : {{ $offre->prix > 0 ? 'acheter' : 'réserver' }} avec</a></p>
            <script nonce="{{ \Illuminate\Support\Facades\Vite::cspNonce() }}">
                (() => {
                    const quantite = document.getElementById('quantite'), autres = document.getElementById('autres'), total = document.getElementById('total');
                    const suivre = () => {
                        const nombre = Number(quantite.value);
                        if (autres) {
                            autres.hidden = nombre < 2;
                            autres.querySelectorAll('[data-billet]').forEach((ligne) => { ligne.hidden = Number(ligne.dataset.billet) > nombre; });
                        }
                        if (total) { total.textContent = new Intl.NumberFormat('fr-FR').format(nombre * Number(total.dataset.prix)) + ' F CFA'; }
                    };
                    quantite.addEventListener('change', suivre);
                    suivre();
                })();
            </script>
        @endif
    </article>
@endsection
