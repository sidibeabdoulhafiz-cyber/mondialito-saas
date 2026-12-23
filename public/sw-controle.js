/*
 * Service worker de la page « Contrôle sans connexion » : sans réseau, il rouvre la page et ses scripts gardés sur le
 * téléphone. Il ne touche à aucune autre page.
 */
const CACHE = 'controle-v1';

self.addEventListener('install', () => self.skipWaiting());
self.addEventListener('activate', (event) => event.waitUntil(self.clients.claim()));

const avecDelai = (requete) => new Promise((ok, non) => {
    const minuterie = setTimeout(() => non(new Error('trop long')), 5000);
    fetch(requete).then((r) => { clearTimeout(minuterie); ok(r); }, non);
});

self.addEventListener('fetch', (event) => {
    const url = new URL(event.request.url);
    if (event.request.method !== 'GET' || url.origin !== self.location.origin) return;

    // La page : le réseau d'abord, sauf s'il ne répond pas en 5 secondes.
    if (event.request.mode === 'navigate') {
        event.respondWith((async () => {
            const gardee = await caches.match(url.pathname, { cacheName: CACHE, ignoreVary: true });
            if (!gardee) return fetch(event.request);
            return avecDelai(event.request).then((r) => (r.status >= 500 ? gardee : r)).catch(() => gardee);
        })());
        return;
    }

    // Les scripts ont une empreinte dans leur nom : la copie gardée est toujours la bonne.
    if (url.pathname.startsWith('/build/')) {
        event.respondWith(caches.match(url.pathname, { cacheName: CACHE, ignoreVary: true }).then((r) => r ?? fetch(event.request)));
    }
});
