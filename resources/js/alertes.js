/**
 * Alertes Web Push du site de l'organisation (repris de Mondialito Sports) : choix des sujets, désabonnement,
 * et bouton « Suivre ce tournoi » (buts, cartons, coup d'envoi et fin des matchs).
 */
const cle = document.querySelector('meta[name="alertes-cle"]')?.content;
const pris = 'serviceWorker' in navigator && 'PushManager' in window && 'Notification' in window;
const ios = /iPhone|iPad|iPod/.test(navigator.userAgent) || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);

const urlEnOctets = (base64) => {
    const remplissage = '='.repeat((4 - (base64.length % 4)) % 4);
    const brut = atob((base64 + remplissage).replace(/-/g, '+').replace(/_/g, '/'));
    return Uint8Array.from([...brut].map((c) => c.charCodeAt(0)));
};

const appeler = (methode, url, corps) => fetch(url, {
    method: methode,
    headers: {
        'Content-Type': 'application/json',
        Accept: 'application/json',
        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content ?? '',
    },
    body: JSON.stringify(corps),
});

const encodage = () => ((window.PushManager?.supportedContentEncodings ?? ['aesgcm']).includes('aes128gcm') ? 'aes128gcm' : 'aesgcm');

const indisponible = () => {
    if (!cle) return 'Les alertes ne sont pas encore disponibles sur ce site.';
    if (!pris) return ios ? 'Sur iPhone, ajoutez d’abord ce site à l’écran d’accueil (Partager, puis « Sur l’écran d’accueil »).' : 'Ce navigateur ne reçoit pas les alertes.';
    if (Notification.permission === 'denied') return 'Les alertes sont bloquées pour ce site : autorisez-les dans les réglages du navigateur.';
    return null;
};

const abonnement = async (creer) => {
    const reg = await navigator.serviceWorker.register('/sw.js');
    await navigator.serviceWorker.ready;
    let a = await reg.pushManager.getSubscription();
    if (!a && creer) {
        if (await Notification.requestPermission() !== 'granted') return null;
        a = await reg.pushManager.subscribe({ userVisibleOnly: true, applicationServerKey: urlEnOctets(cle) });
    }
    return a;
};

// Choix des sujets (pied de page)
const bloc = document.querySelector('[data-alertes]');
if (bloc) {
    const message = bloc.querySelector('[data-alertes-message]');
    const cases = [...bloc.querySelectorAll('input[name="themes"]')];
    const arreter = bloc.querySelector('[data-alertes-arreter]');
    const dire = (texte) => { message.textContent = texte; };
    const raison = indisponible();

    if (raison) {
        dire(raison);
        bloc.querySelectorAll('button').forEach((b) => { b.disabled = true; });
    } else {
        abonnement(false).then(async (a) => {
            if (!a) return;
            const d = await (await appeler('POST', '/alertes/abonnement/etat', { endpoint: a.endpoint })).json();
            if (d.abonne) {
                cases.forEach((c) => { c.checked = d.themes.includes(c.value); });
                arreter.hidden = false;
                dire('Alertes activées sur ce navigateur.');
            }
        }).catch(() => {});

        bloc.querySelector('form').addEventListener('submit', async (e) => {
            e.preventDefault();
            const themes = cases.filter((c) => c.checked).map((c) => c.value);
            if (!themes.length) { dire('Choisissez au moins un sujet.'); return; }
            try {
                const a = await abonnement(true);
                if (!a) { dire('Autorisation non accordée.'); return; }
                const j = a.toJSON();
                const r = await appeler('POST', '/alertes/abonnement', { endpoint: j.endpoint, keys: j.keys, encodage: encodage(), themes });
                if (!r.ok) throw new Error('refus');
                arreter.hidden = false;
                dire('C’est noté : vous recevrez ces alertes.');
            } catch (erreur) {
                dire('Activation impossible pour le moment. Réessayez.');
            }
        });

        arreter.addEventListener('click', async () => {
            const a = await abonnement(false);
            if (a) {
                const d = await (await appeler('DELETE', '/alertes/abonnement', { endpoint: a.endpoint })).json();
                if (!d.garde) await a.unsubscribe();
            }
            cases.forEach((c) => { c.checked = false; });
            arreter.hidden = true;
            dire('Alertes arrêtées.');
        });
    }
}

// Suivre un tournoi
document.querySelectorAll('[data-suivre-tournoi]').forEach((bouton) => {
    const tournoiId = Number(bouton.dataset.suivreTournoi);
    const message = bouton.parentElement.querySelector('[data-suivi-message]');
    let suit = false;
    const afficher = () => { bouton.textContent = suit ? 'Ne plus suivre ce tournoi' : 'Suivre ce tournoi (alertes)'; };
    const raison = indisponible();

    if (raison) { bouton.disabled = true; if (message) message.textContent = raison; return; }

    abonnement(false).then(async (a) => {
        if (!a) return;
        suit = (await (await appeler('POST', '/alertes/suivi/etat', { endpoint: a.endpoint, tournoi_id: tournoiId })).json()).suit;
        afficher();
    }).catch(() => {});

    bouton.addEventListener('click', async () => {
        bouton.disabled = true;
        try {
            const a = await abonnement(!suit);
            if (!a) { if (message) message.textContent = 'Autorisation non accordée.'; return; }
            const j = a.toJSON();
            const r = await appeler('POST', '/alertes/suivi', { endpoint: j.endpoint, keys: j.keys, encodage: encodage(), tournoi_id: tournoiId, suivre: !suit });
            if (!r.ok) throw new Error('refus');
            suit = (await r.json()).suit;
            afficher();
            if (message) message.textContent = suit ? 'Vous serez alerté à chaque but, carton et fin de match.' : 'Vous ne suivez plus ce tournoi.';
        } catch (erreur) {
            if (message) message.textContent = 'Action impossible pour le moment. Réessayez.';
        } finally {
            bouton.disabled = false;
        }
    });
});
