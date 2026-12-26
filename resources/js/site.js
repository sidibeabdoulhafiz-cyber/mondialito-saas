/**
 * Animations des pages publiques, toutes avec GSAP : entrée du haut de page, sections au défilement, carrousel, élément
 * tournant du thème et score qui change. Rien n'est caché en CSS : sans script, ou avec « réduire les animations », la page
 * s'affiche telle quelle.
 */
import { gsap } from 'gsap';
import { ScrollTrigger } from 'gsap/ScrollTrigger';

gsap.registerPlugin(ScrollTrigger);

const tous = (selecteur, racine = document) => [...racine.querySelectorAll(selecteur)];
const calme = window.matchMedia('(prefers-reduced-motion: reduce)');

/** Repères du carrousel : un bouton par diapositive, celui de la diapositive affichée est marqué. */
const carrousel = (section) => {
    const piste = section.querySelector('.piste');
    const diapos = tous('.diapo', piste);

    if (diapos.length < 2) {
        return;
    }

    const reperes = document.createElement('div');
    reperes.className = 'reperes';
    const boutons = diapos.map((diapo, i) => {
        const bouton = document.createElement('button');
        bouton.type = 'button';
        bouton.setAttribute('aria-label', `Diapositive ${i + 1} sur ${diapos.length}`);
        bouton.addEventListener('click', () => {
            const depart = diapo.offsetLeft - (piste.clientWidth - diapo.offsetWidth) / 2;
            piste.style.scrollSnapType = 'none';
            gsap.to(piste, {
                scrollLeft: depart, duration: calme.matches ? 0 : 0.6, ease: 'power2.inOut', overwrite: true,
                onComplete: () => { piste.style.scrollSnapType = ''; },
            });
        });
        reperes.append(bouton);

        return bouton;
    });
    section.append(reperes);

    const suivre = new IntersectionObserver((vues) => vues.forEach((vue) => {
        if (vue.isIntersecting) {
            boutons.forEach((bouton, i) => bouton.toggleAttribute('aria-current', diapos[i] === vue.target));
        }
    }), { root: piste, threshold: 0.6 });
    diapos.forEach((diapo) => suivre.observe(diapo));
};

tous('.carrousel').forEach(carrousel);

// Le menu « Plus » du téléphone se ferme en touchant ailleurs ou avec Échap.
const plus = document.querySelector('.barre details');

if (plus) {
    document.addEventListener('click', (evenement) => { if (!plus.contains(evenement.target)) { plus.open = false; } });
    document.addEventListener('keydown', (evenement) => { if (evenement.key === 'Escape') { plus.open = false; } });
}

gsap.matchMedia().add('(prefers-reduced-motion: no-preference)', () => {
    // Page rechargée par le direct, ou script arrivé après la lecture : pas d'entrée, le contenu ne clignote pas.
    const recharge = performance.getEntriesByType('navigation')[0]?.type === 'reload';

    if (!recharge && performance.now() < 1500) {
        const tete = tous('.nuit .etiquette, .nuit h1, .nuit .repere, .nuit .duel, .nuit .boutons, .nuit .recherche, .page > h1, .page > article > h1');
        const visibles = tete.filter((element) => element.closest('.diapo') === null);
        gsap.timeline({ defaults: { duration: 0.6, ease: 'power3.out' } })
            .from('.nuit .fond', { scale: 1.08, duration: 1 }, 0)
            .from(visibles, { y: 28, opacity: 0, stagger: 0.08 }, 0)
            .from('.diapo:first-child', { scale: 0.96, opacity: 0 }, 0.1);
    }

    // Cartes et sections encore sous l'écran : elles montent en arrivant. Opacité seule : le clavier les atteint toujours.
    const attente = recharge ? [] : tous('.carte-match, .affiche, .grille > *, .encart, .liste, .page table, .chiffres > div, .etapes li, .offres > li, .partenaires li')
        .filter((element) => element.getBoundingClientRect().top > window.innerHeight);
    const montrer = (elements) => gsap.to(elements, { y: 0, opacity: 1, duration: 0.5, stagger: { amount: 0.25 }, ease: 'power2.out', overwrite: true, clearProps: 'transform,opacity' });
    const toutMontrer = () => { ScrollTrigger.getAll().forEach((declencheur) => declencheur.vars.id === 'attente' && declencheur.kill()); gsap.set(attente, { clearProps: 'transform,opacity' }); };

    if (attente.length) {
        gsap.set(attente, { y: 26, opacity: 0 });
        ScrollTrigger.batch(attente, { id: 'attente', start: 'top 94%', once: true, onEnter: montrer });
        window.addEventListener('beforeprint', toutMontrer);
        // Un saut vers une partie de la page : elle est déjà là, sans attendre l'animation.
        window.addEventListener('hashchange', toutMontrer);
        document.addEventListener('click', ({ target }) => { if (target.closest('a[href*="#"]')) { toutMontrer(); } });
        document.addEventListener('focusin', ({ target }) => { const carte = attente.find((element) => element.contains(target)); if (carte) { montrer(carte); } });
    }

    tous('.decor.tournant').forEach((element) => gsap.to(element, {
        rotation: 180, ease: 'none', scrollTrigger: { trigger: element.closest('.nuit'), start: 'top top', end: 'bottom top', scrub: 0.6 },
    }));

    // Un but : le score bat une fois.
    const but = new MutationObserver((changements) => changements.forEach(({ target }) => {
        gsap.fromTo(target, { scale: 1.35 }, { scale: 1, duration: 0.7, ease: 'elastic.out(1, 0.5)', overwrite: true });
    }));
    tous('[data-score]').forEach((score) => but.observe(score, { childList: true }));

    return () => { but.disconnect(); window.removeEventListener('beforeprint', toutMontrer); };
});
