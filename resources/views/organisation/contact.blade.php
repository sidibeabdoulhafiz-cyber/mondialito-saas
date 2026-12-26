@extends('organisation.layout')

@section('titre', 'Contact')

@section('tete')
    <section class="nuit bandeau">
        <div class="cadre">
            <h1>Contacter {{ $organisation->nom }}</h1>
        </div>
    </section>
@endsection

@section('contenu')
    @if (session('succes'))
        <p role="status"><strong>{{ session('succes') }}</strong></p>
    @endif

    @if ($organisation->telephone)
        <p>Urgence le jour d’un match : <a href="https://wa.me/{{ preg_replace('/\D/', '', $organisation->telephone) }}">WhatsApp {{ $organisation->telephone }}</a></p>
    @endif

    <form method="post" action="/contact">
        @csrf
        <p><label>Nom<br><input name="nom" autocomplete="name" @error('nom') aria-invalid="true" aria-describedby="erreur-nom" @enderror value="{{ old('nom') }}" required maxlength="120"></label> @error('nom')<br><small id="erreur-nom">{{ $message }}</small>@enderror</p>
        <p><label>E-mail<br><input type="email" name="email" autocomplete="email" @error('email') aria-invalid="true" aria-describedby="erreur-email" @enderror value="{{ old('email') }}" required></label> @error('email')<br><small id="erreur-email">{{ $message }}</small>@enderror</p>
        <p><label>Téléphone (facultatif)<br><input type="tel" name="telephone" autocomplete="tel" value="{{ old('telephone') }}" maxlength="30"></label></p>
        <p><label>Sujet<br><input name="sujet" @error('sujet') aria-invalid="true" aria-describedby="erreur-sujet" @enderror value="{{ old('sujet') }}" required maxlength="160"></label> @error('sujet')<br><small id="erreur-sujet">{{ $message }}</small>@enderror</p>
        <p><label>Message<br><textarea name="message" @error('message') aria-invalid="true" aria-describedby="erreur-message" @enderror rows="6" required minlength="10" maxlength="5000">{{ old('message') }}</textarea></label> @error('message')<br><small id="erreur-message">{{ $message }}</small>@enderror</p>
        <p style="display:none" aria-hidden="true"><label>Site web <input name="site_web" tabindex="-1" autocomplete="off"></label></p>
        <p><button type="submit">Envoyer</button></p>
    </form>
@endsection
