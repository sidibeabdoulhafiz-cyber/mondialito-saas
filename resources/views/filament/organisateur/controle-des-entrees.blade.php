{{-- Contrôle à l'entrée (repris de Mondialito Sports). Gros boutons : on s'en sert debout, au soleil, d'une main. --}}
<x-filament-panels::page>
    <div style="display:grid;gap:1rem;width:100%;max-width:28rem;margin-inline:auto"
        x-data="{
            etat: 'arret', erreur: '', arreterCamera: null,
            async scanner() {
                this.erreur = ''; this.etat = 'ouverture';
                try {
                    await import(@js($module));
                    this.arreterCamera = await window.msScanneur.ouvrir(this.$refs.video, async (texte) => { this.arreter(); await $wire.ouvrir(texte); });
                    this.etat = 'lecture';
                } catch (e) { this.erreur = e.message; this.arreter(); }
            },
            arreter() { this.arreterCamera?.(); this.arreterCamera = null; this.etat = 'arret'; },
            destroy() { this.arreter(); },
        }">
        @if ($resultat !== null)
            <div role="alert" style="border-radius:1rem;padding:1.75rem 1.25rem;text-align:center;color:#fff;background:{{ $resultat ? '#15803d' : '#b91c1c' }}">
                <p style="font-size:2.25rem;line-height:1.1;font-weight:800">{{ $resultat ? 'Entrée OK' : 'Refusé' }}</p>
                <p style="margin-top:.5rem;font-weight:600">{{ $message }}</p>
            </div>
        @endif

        @if ($billet)
            <x-filament::section>
                <p style="font-size:1.25rem;font-weight:700;overflow-wrap:anywhere">{{ $billet->titulaire }}</p>
                <p>{{ $billet->offre->libelle }} · {{ $billet->offre->tournoi->nom }}</p>
                @if ($billet->offre->rencontre)<p>{{ $billet->offre->rencontre->affiche() }}@if ($billet->offre->rencontre->date_heure), {{ $billet->offre->rencontre->date_heure->translatedFormat('l j F à H\hi') }}@endif</p>@endif
                <p style="margin-top:.5rem"><strong>{{ $billet->numero }}</strong> · {{ $billet->libelleStatut() }}</p>
                @if ($billet->statut === 'valide')
                    <button type="button" wire:click="valider" wire:loading.attr="disabled" style="margin-top:1rem;width:100%;min-height:3.75rem;border-radius:1rem;background:#15803d;color:#fff;font-size:1.25rem;font-weight:700">Valider l’entrée</button>
                @endif
            </x-filament::section>
        @endif

        @if ($licence)
            <x-filament::section>
                <div style="display:flex;gap:1rem;align-items:center">
                    @if ($licence->joueur?->photo)
                        <img src="{{ Storage::disk('public')->url($licence->joueur->photo) }}" alt="" style="width:5rem;height:5rem;border-radius:1rem;object-fit:cover">
                    @endif
                    <div style="min-width:0">
                        <p style="font-size:1.25rem;font-weight:700;overflow-wrap:anywhere">{{ $licence->joueur?->nomComplet() }}</p>
                        <p>{{ $licence->equipe?->nom }} · {{ $licence->tournoi?->nom }}</p>
                        <p><strong>{{ $licence->numero_licence }}</strong></p>
                    </div>
                </div>
                <p role="status" style="margin-top:1rem;border-radius:1rem;padding:1rem;text-align:center;font-size:1.25rem;font-weight:700;color:#fff;background:{{ $licence->estValide() ? '#15803d' : '#b91c1c' }}">
                    {{ $licence->estValide() ? 'Licence valide' : ($licence->statut === \App\Enums\StatutLicence::Suspendue ? 'Licence suspendue' : 'Licence expirée') }}
                </p>
            </x-filament::section>
        @endif

        <div wire:ignore style="display:grid;gap:.75rem">
            <div x-show="etat !== 'arret'" x-cloak style="position:relative;overflow:hidden;border-radius:1rem;background:#000;aspect-ratio:1">
                <video x-ref="video" playsinline muted autoplay style="width:100%;height:100%;object-fit:cover"></video>
                <div aria-hidden="true" style="position:absolute;inset:15%;border:4px solid #facc15;border-radius:1rem"></div>
            </div>
            <p x-show="etat !== 'arret'" x-cloak style="text-align:center">Placez le QR code dans le cadre.</p>
            <p x-show="erreur" x-cloak x-text="erreur" role="alert" style="font-weight:600"></p>
            @if ($module)
                <x-filament::button x-show="etat === 'arret'" x-on:click="$wire.suivant(); scanner()" size="xl" icon="heroicon-o-qr-code" style="min-height:3.5rem">Scanner un QR code</x-filament::button>
            @else
                <p>Le module de lecture n’est pas installé sur ce serveur : tapez le numéro du billet.</p>
            @endif
            <x-filament::button x-show="etat !== 'arret'" x-cloak x-on:click="arreter()" color="gray" size="xl">Arrêter la caméra</x-filament::button>
        </div>

        <x-filament::section>
            <form wire:submit="chercher" style="display:grid;gap:.75rem">
                <label for="numero" style="font-weight:600">Numéro du billet ou de la licence</label>
                <x-filament::input.wrapper>
                    <x-filament::input id="numero" type="text" wire:model="numero" autocomplete="off" autocapitalize="characters" placeholder="B-7K3P9Q ou MS-2026-7K3P9" />
                </x-filament::input.wrapper>
                <x-filament::button type="submit" color="gray" size="lg">Rechercher</x-filament::button>
                <p style="font-size:.875rem;opacity:.75">Si la caméra ne lit pas le QR code, tapez le numéro inscrit dessous.</p>
            </form>
        </x-filament::section>
    </div>
</x-filament-panels::page>
