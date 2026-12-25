/**
 * Contrôle des billets sans connexion. La liste signée et les entrées à envoyer restent sur le téléphone ; chaque
 * entrée part tout de suite si le réseau répond, sinon à son retour. La liste ne contient pas les codes des QR codes,
 * seulement leur empreinte.
 */
import './scanneur.js';

const page = document.querySelector('[data-controle]');
const { liste: urlListe, entrees: urlEntrees, cle, validite } = page.dataset;
const DELAI = 4000;
const $ = (nom) => page.querySelector(`[data-${nom}]`);
const maintenant = () => Math.floor(Date.now() / 1000);

const lire = (nom, defaut) => {
    try { return JSON.parse(localStorage.getItem(`${cle}:${nom}`)) ?? defaut; } catch (e) { return defaut; }
};
const ecrire = (nom, valeur) => localStorage.setItem(`${cle}:${nom}`, JSON.stringify(valeur));

let arreterCamera = null;
let choisi = null;
let envoiEnCours = null;
let validationEnCours = false;

// La liste d'un autre contrôleur ne reste pas sur le téléphone ; ses entrées non envoyées, si : lui seul peut les envoyer.
Object.keys(localStorage).filter((k) => k.startsWith('controle:') && k.endsWith(':liste') && k !== `${cle}:liste`).forEach((k) => localStorage.removeItem(k));

/** Heure du serveur, même si l'horloge du téléphone est fausse. */
const heureServeur = (liste) => liste.emise_at + Math.max(0, maintenant() - liste.recue_at);
const perimee = (liste) => { const age = maintenant() - liste.recue_at; return age < -300 || age > Number(validite) * 3600; };
const heure = (secondes) => new Date(secondes * 1000).toLocaleString('fr-FR', { day: 'numeric', month: 'long', hour: '2-digit', minute: '2-digit' });

const listeValable = () => {
    const liste = lire('liste', null);
    if (liste && perimee(liste)) { localStorage.removeItem(`${cle}:liste`); return null; }
    return liste;
};

async function appeler(url, corps = null, delai = DELAI) {
    const arret = new AbortController();
    const minuterie = setTimeout(() => arret.abort(), delai);
    try {
        const jeton = decodeURIComponent(document.cookie.match(/(?:^|; )XSRF-TOKEN=([^;]+)/)?.[1] ?? '');
        const r = await fetch(url, {
            method: corps ? 'POST' : 'GET',
            headers: { Accept: 'application/json', 'X-XSRF-TOKEN': jeton, ...(corps ? { 'Content-Type': 'application/json' } : {}) },
            body: corps ? JSON.stringify(corps) : undefined,
            redirect: 'error',
            signal: arret.signal,
        });
        if (!r.ok) throw Object.assign(new Error('refus'), { statut: r.status });
        return await r.json();
    } finally {
        clearTimeout(minuterie);
    }
}

const messageErreur = (e) => {
    if ([401, 419].includes(e.statut)) return 'Votre connexion a expiré : reconnectez-vous. Les entrées restent sur ce téléphone.';
    if (e.statut === 403) return 'Vous n’avez plus le droit de contrôler les billets. Les entrées restent sur ce téléphone.';
    if (e.statut === 422) return 'Envoi refusé : la liste est trop ancienne. Prévenez l’organisation, les entrées restent sur ce téléphone.';
    return 'Pas de réseau pour le moment.';
};

function resultat(ok, titre, message) {
    const bloc = $('resultat');
    bloc.hidden = false;
    bloc.className = ok ? 'ok' : 'non';
    bloc.querySelector('strong').textContent = titre;
    bloc.querySelector('p').textContent = message;
}

function afficher() {
    const liste = listeValable();
    const file = lire('file', []);
    const aVerifier = lire('verifier', []);
    $('etat-liste').textContent = liste
        ? `${liste.billets.length} billet(s) sur ce téléphone, liste du ${heure(liste.recue_at)}. Valable ${validite} h.`
        : 'Aucune liste sur ce téléphone. Téléchargez-la avant le match, avec du réseau.';
    $('telecharger').textContent = liste ? 'Mettre la liste à jour' : 'Télécharger la liste';
    $('outils').hidden = !liste;
    $('attente').textContent = file.length ? `${file.length} entrée(s) à envoyer dès le retour du réseau.` : 'Toutes les entrées sont envoyées.';
    $('envoyer').hidden = !file.length;
    $('effacer').hidden = !liste;
    $('verifier').hidden = !aVerifier.length;
    $('verifier-liste').replaceChildren(...aVerifier.map((v) => Object.assign(document.createElement('li'), { textContent: `${v.numero} : ${v.message}` })));
}

function suivant() {
    choisi = null;
    $('resultat').hidden = true;
    $('billet').hidden = true;
}

function montrer(billet) {
    suivant();
    if (!billet) {
        resultat(false, 'Inconnu', 'Ce billet n’est pas dans la liste de ce téléphone. Acheté il y a peu ? Mettez la liste à jour.');
        return;
    }
    choisi = billet;
    $('billet').hidden = false;
    $('titulaire').textContent = billet.t;
    $('offre').textContent = billet.o;
    $('numero-lu').textContent = billet.n;
    $('valider').hidden = billet.s !== 'valide';
    if (billet.s === 'annule') resultat(false, 'Refusé', 'Billet annulé : entrée refusée.');
    if (billet.s === 'utilise') resultat(false, 'Refusé', billet.a ? `Billet déjà utilisé le ${heure(billet.a)}.` : 'Billet déjà utilisé.');
}

async function empreinte(texte) {
    const octets = await crypto.subtle.digest('SHA-256', new TextEncoder().encode(texte));
    return [...new Uint8Array(octets)].map((o) => o.toString(16).padStart(2, '0')).join('');
}

async function chercher(texte) {
    const liste = listeValable();
    if (!liste) { afficher(); return; }
    let code = null;
    try { code = new URL(texte).searchParams.get('billet'); } catch (e) { /* un numéro tapé */ }
    if (code) {
        const c = await empreinte(code);
        montrer(liste.billets.find((b) => b.c === c));
        return;
    }
    const numero = texte.trim().toUpperCase();
    if (/\/LICENCE\/|^MS-/.test(numero)) {
        suivant();
        resultat(false, 'Licence', 'Une licence se vérifie sur la page « Contrôle des entrées », avec du réseau.');
        return;
    }
    montrer(liste.billets.find((b) => b.n === (numero.startsWith('B-') ? numero : `B-${numero}`)));
}

function marquer(numero, statut, a) {
    const liste = lire('liste', null);
    const billet = liste?.billets.find((b) => b.n === numero);
    if (!billet) return;
    billet.s = statut;
    if (a) billet.a = a;
    ecrire('liste', liste);
}

const retirer = (numeros) => ecrire('file', lire('file', []).filter((e) => !numeros.includes(e.numero)));

async function valider() {
    const billet = choisi;
    const liste = listeValable();
    if (!billet || !liste) return;
    $('valider').disabled = true;
    validationEnCours = true;   // l'envoi différé attend la réponse : le contrôleur n'a encore laissé entrer personne
    const entree = { numero: billet.n, a: heureServeur(liste), hors_ligne: true, emise_at: liste.emise_at, signature: liste.signature };
    let reponse = null;

    try {
        // Gardée avant l'envoi : une page fermée au mauvais moment ne perd rien.
        ecrire('file', [...lire('file', []), entree]);
        marquer(billet.n, 'utilise', maintenant());
    } catch (e) {
        resultat(false, 'Erreur', 'La mémoire de ce téléphone est pleine : cette entrée n’est pas enregistrée.');
        $('valider').disabled = false;
        validationEnCours = false;
        return;
    }

    if (navigator.onLine) {
        try {
            reponse = (await appeler(urlEntrees, { emise_at: entree.emise_at, signature: entree.signature, entrees: [{ numero: entree.numero, a: entree.a, hors_ligne: false }] })).resultats[0];
            retirer([billet.n]);
        } catch (e) { /* le réseau ne répond pas : la liste du téléphone décide */ }
    }

    validationEnCours = false;
    $('valider').disabled = false;
    $('valider').hidden = true;
    if (!reponse) resultat(true, 'Entrée OK', `${billet.t} · sans connexion, à envoyer plus tard.`);
    else resultat(reponse.etat === 'ok', reponse.etat === 'ok' ? 'Entrée OK' : 'Refusé', reponse.message);
    afficher();
}

/** Envoie les entrées en attente, liste par liste. */
function envoyer(silencieux = true) {
    if (validationEnCours) return Promise.resolve(false);
    envoiEnCours ??= (async () => {
        await null;   // sinon une file vide finirait avant l'affectation, et bloquerait tous les envois suivants
        try {
            for (let file = lire('file', []); file.length; file = lire('file', [])) {
                const lot = file.filter((e) => e.signature === file[0].signature).slice(0, 100);
                const { resultats } = await appeler(urlEntrees, {
                    emise_at: lot[0].emise_at, signature: lot[0].signature,
                    entrees: lot.map(({ numero, a }) => ({ numero, a, hors_ligne: true })),
                }, 20000);
                const problemes = resultats.filter((r) => r.etat !== 'ok');
                if (problemes.length) ecrire('verifier', [...lire('verifier', []), ...problemes]);
                retirer(lot.map((e) => e.numero));
            }
            $('message').textContent = silencieux ? '' : 'Entrées envoyées.';
            return true;
        } catch (e) {
            if (!silencieux || e.statut) $('message').textContent = messageErreur(e);
            return false;
        } finally {
            envoiEnCours = null;
            afficher();
        }
    })();
    return envoiEnCours;
}

async function telecharger() {
    $('telecharger').disabled = true;
    $('message').textContent = 'Téléchargement…';
    try {
        // D'abord les entrées en attente, pour que la nouvelle liste en tienne compte.
        await envoyer();
        const liste = { ...(await appeler(urlListe, null, 60000)), recue_at: maintenant() };
        // Une entrée faite pendant le téléchargement, ou pas encore envoyée, reste « utilisée ».
        const enAttente = new Set(lire('file', []).map((e) => e.numero));
        liste.billets.forEach((b) => { if (enAttente.has(b.n)) b.s = 'utilise'; });
        ecrire('liste', liste);
        await garderLaPage();
        $('message').textContent = pret ? 'Liste prête : le contrôle marche maintenant sans réseau.' : 'Liste prête. Gardez cette page ouverte : ce navigateur ne peut pas la rouvrir sans réseau.';
    } catch (e) {
        $('message').textContent = e.name === 'QuotaExceededError' ? 'La mémoire de ce téléphone est pleine : la liste n’est pas enregistrée.' : messageErreur(e);
    } finally {
        $('telecharger').disabled = false;
        afficher();
    }
}

/** Garde la page et ses scripts pour l'ouvrir sans réseau. */
let pret = false;
async function garderLaPage() {
    if (!('serviceWorker' in navigator) || !('caches' in window)) return;
    try {
        await navigator.serviceWorker.register('/sw-controle.js', { scope: location.pathname });
        const cache = await caches.open('controle-v1');
        const fichiers = JSON.parse(page.dataset.fichiers);
        await cache.addAll([location.pathname, ...fichiers]);
        const gardes = [location.pathname, ...fichiers].map((f) => new URL(f, location.href).pathname);
        for (const requete of await cache.keys()) {
            const chemin = new URL(requete.url).pathname;
            if (chemin.startsWith('/build/') && !gardes.includes(chemin)) await cache.delete(requete);
        }
        pret = true;
    } catch (e) { pret = false; }
}

function arreter() {
    arreterCamera?.();
    arreterCamera = null;
    $('camera').hidden = true;
    $('scanner').hidden = false;
}

async function scanner() {
    suivant();
    $('erreur-camera').textContent = '';
    $('camera').hidden = false;
    $('scanner').hidden = true;
    try {
        arreterCamera = await window.msScanneur.ouvrir($('video'), (texte) => { arreter(); chercher(texte); });
    } catch (e) {
        arreter();
        $('erreur-camera').textContent = e.message;
    }
}

$('telecharger').addEventListener('click', telecharger);
$('scanner').addEventListener('click', scanner);
$('arreter').addEventListener('click', arreter);
$('valider').addEventListener('click', valider);
$('envoyer').addEventListener('click', () => envoyer(false));
$('vu').addEventListener('click', () => { localStorage.removeItem(`${cle}:verifier`); afficher(); });
$('effacer').addEventListener('click', () => { localStorage.removeItem(`${cle}:liste`); suivant(); $('message').textContent = 'Liste effacée de ce téléphone.'; afficher(); });
$('recherche').addEventListener('submit', (e) => {
    e.preventDefault();
    const champ = $('numero');
    if (champ.value.trim()) chercher(champ.value);
    champ.value = '';
});
window.addEventListener('online', () => envoyer());
document.addEventListener('visibilitychange', () => { if (document.hidden) arreter(); else if (lire('file', []).length) envoyer(); });
setInterval(() => { if (navigator.onLine && lire('file', []).length) envoyer(); }, 30000);

if (!window.crypto?.subtle) {
    $('message').textContent = 'Le contrôle sans connexion demande une adresse sécurisée (https).';
    $('telecharger').disabled = true;
}
afficher();
if (lire('file', []).length) envoyer();
