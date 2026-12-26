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
    // Annonce du nouveau score aux lecteurs d'écran, sans rien montrer (WCAG 4.1.3).
    const annonce = document.createElement('div');
    annonce.setAttribute('role', 'status');
    annonce.style.cssText = 'position:absolute;width:1px;height:1px;overflow:hidden;clip-path:inset(50%)';
    document.body.append(annonce);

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

        annonce.textContent = etats[0]?.closest('li, .match')?.textContent.replace(/\s+/g, ' ').trim() ?? '';

        // Page d'un match : un but ou un carton recharge la page, pour montrer son auteur.
        if (page.dataset.directMatch === evenement.rencontre && evenement.en_direct) {
            window.setTimeout(() => window.location.reload(), 3000 + Math.random() * 7000);
        }

        if (etaitEnDirect && !evenement.en_direct) {
            // Étalé sur 15 secondes : à la fin d'une finale, mille pages ne se rechargent pas en même temps.
            window.setTimeout(() => window.location.reload(), 1500 + Math.random() * 15000);
        }
    });

    // Entre 30 et 40 secondes, pour la même raison.
    window.setInterval(() => {
        if (!connecte && document.visibilityState === 'visible') {
            window.location.reload();
        }
    }, 30000 + Math.random() * 10000);
}
