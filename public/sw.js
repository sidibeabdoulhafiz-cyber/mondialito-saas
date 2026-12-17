/*
 * Service worker des sites d'organisation (repris de Mondialito Sports) : il affiche les alertes Web Push et
 * ouvre la bonne page au clic. Aucune page n'est mise en cache : scores et classements viennent toujours du serveur.
 */
self.addEventListener('install', () => self.skipWaiting());
self.addEventListener('activate', (event) => event.waitUntil(self.clients.claim()));

self.addEventListener('push', (event) => {
    let d = {};
    try {
        d = event.data ? event.data.json() : {};
    } catch (e) {
        d = { corps: event.data ? event.data.text() : '' };
    }
    event.waitUntil(self.registration.showNotification(d.titre || 'Alerte', {
        body: d.corps || '',
        tag: d.tag || undefined,
        lang: 'fr',
        data: { url: d.url || '/' },
    }));
});

self.addEventListener('notificationclick', (event) => {
    event.notification.close();
    const cible = new URL(event.notification.data?.url || '/', self.location.origin).href;
    event.waitUntil((async () => {
        const fenetres = await self.clients.matchAll({ type: 'window', includeUncontrolled: true });
        for (const f of fenetres) {
            if (f.url === cible && 'focus' in f) return f.focus();
        }
        return self.clients.openWindow(cible);
    })());
});

// Le navigateur a renouvelé l'abonnement : on prévient le site pour garder les mêmes sujets.
self.addEventListener('pushsubscriptionchange', (event) => {
    event.waitUntil((async () => {
        const ancien = event.oldSubscription;
        const nouveau = event.newSubscription || (ancien ? await self.registration.pushManager.subscribe(ancien.options) : null);
        if (!nouveau || !ancien) return;
        await fetch('/alertes/renouveler', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
            body: JSON.stringify({ ancien: ancien.endpoint, nouveau: nouveau.toJSON() }),
        });
    })());
});
