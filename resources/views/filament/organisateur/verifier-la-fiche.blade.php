{{-- Prise de la photo de la fiche cochée et lecture des cases dans le navigateur (reprise de Mondialito Sports). --}}
<div x-data="{
        etat: 'attente', progres: 0, apercu: null, erreur: '',
        async lire(e) {
            const f = e.target.files?.[0];
            e.target.value = '';
            if (!f) return;
            const layouts = @js($layouts);
            const codes = Object.keys(layouts);
            if (!codes.length) { this.erreur = 'Imprimez d’abord la fiche à cocher de ce match.'; this.etat = 'erreur'; return; }
            this.etat = 'lecture'; this.erreur = ''; this.progres = 0; this.apercu = null;
            try {
                await import(@js($module));
                const { lireFiche, photoReduite } = window.msLectureFiche;
                // Le QR code dit quelle impression ; sinon la plus récente
                let r = await lireFiche(f, layouts[codes[0]], (p) => this.progres = p);
                if (r.ok && r.code && layouts[r.code] && r.code !== codes[0]) r = await lireFiche(f, layouts[r.code], (p) => this.progres = p);
                if (!r.ok) { this.erreur = r.erreur; this.etat = 'erreur'; return; }
                this.apercu = r.apercu;
                this.etat = 'envoi';
                const blob = await photoReduite(r.photo);
                await new Promise((ok) => $wire.upload('photo', new File([blob], 'fiche.jpg', { type: 'image/jpeg' }), ok, ok));
                await $wire.comparer(r.code, r.valeurs);
                this.etat = 'fini';
            } catch (err) { console.error(err); this.erreur = 'Lecture impossible sur cet appareil. Réessayez avec une photo nette.'; this.etat = 'erreur'; }
        },
    }">
    <x-filament::section compact>
        @if (! $aUneFiche)
            <p>Aucune fiche n’a encore été imprimée pour ce match.
                <x-filament::link :href="$urlFiche" target="_blank">Imprimer la fiche à cocher</x-filament::link>, puis revenez ici après le match.</p>
        @elseif (! $module)
            <p>Le module de lecture n’est pas installé sur ce serveur (fichiers « public/build » manquants).</p>
        @else
            <label style="display:flex;flex-direction:column;align-items:center;gap:.5rem;padding:2rem 1rem;text-align:center;cursor:pointer;border:2px dashed rgba(var(--primary-500),.5);border-radius:1rem"
                :style="etat === 'lecture' || etat === 'envoi' ? { pointerEvents: 'none', opacity: .6 } : {}">
                <x-filament::icon icon="heroicon-o-camera" style="width:2.5rem;height:2.5rem;color:rgb(var(--primary-500))" />
                <strong style="font-size:1.125rem">Prendre la photo de la fiche</strong>
                <span style="opacity:.7">ou choisir une photo déjà prise</span>
                <input type="file" accept="image/*" capture="environment" class="sr-only" style="position:absolute;width:1px;height:1px;opacity:0" x-on:change="lire($event)">
            </label>
            <p x-show="etat === 'lecture' || etat === 'envoi'" x-cloak style="margin-top:1rem;font-weight:600"
                x-text="etat === 'lecture' ? 'Lecture des cases… ' + progres + ' %' : 'Comparaison avec le match…'"></p>
            <p x-show="etat === 'erreur'" x-cloak x-text="erreur" role="alert" style="margin-top:1rem;font-weight:600;color:rgb(var(--danger-600))"></p>
        @endif
    </x-filament::section>
    <figure x-show="apercu" x-cloak style="margin-top:1rem">
        <img :src="apercu" alt="Fiche redressée : les cases lues comme cochées sont entourées en vert" style="width:100%;border-radius:.75rem">
        <figcaption style="margin-top:.5rem;font-size:.75rem;opacity:.7">La fiche telle que lue : cases cochées entourées en vert. Si une case est mal lue, cochez plus franchement et reprenez la photo.</figcaption>
    </figure>
</div>
