/**
 * Score en direct de l'espace public (cahier des charges) : la page d'un tournoi en cours écoute son canal
 * « tournoi.{id} » sur Reverb et met à jour le score et l'état de chaque match sans se recharger.
 * Un match qui se termine recharge la page (classements, buteurs, tableau).
 * Secours repris de Mondialito Sports : sans connexion au direct, la page se recharge toutes les 30 s
 * quand elle est visible.
 */
import './echo';

const page = document.querySelector('[data-direct-tournoi]');

if (page) {
    let connecte = false;
    const connexion = window.Echo.connector.pusher.connection;
    connexion.bind('state_change', ({ current }) => {
        connecte = current === 'connected';
    });

    window.Echo.channel(`tournoi.${page.dataset.directTournoi}`).listen('.rencontre.mise-a-jour', (evenement) => {
        const etats = document.querySelectorAll(`[data-etat="${evenement.rencontre}"]`);
        const etaitEnDirect = [...etats].some((element) => element.dataset.enDirect === '1');

        document.querySelectorAll(`[data-score="${evenement.rencontre}"]`).forEach((element) => {
            element.textContent = evenement.score;
        });
        etats.forEach((element) => {
            element.textContent = evenement.etat;
            element.dataset.enDirect = evenement.en_direct ? '1' : '0';
        });

        if (etaitEnDirect && !evenement.en_direct) {
            window.setTimeout(() => window.location.reload(), 1500);
        }
    });

    window.setInterval(() => {
        if (!connecte && document.visibilityState === 'visible') {
            window.location.reload();
        }
    }, 30000);
}
