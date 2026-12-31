/**
 * Espaces de gestion : le titre et les premiers blocs montent en arrivant, avec GSAP. Rien n'est caché en CSS : sans script,
 * ou avec « réduire les animations », la page s'affiche telle quelle.
 */
import { gsap } from 'gsap';

let entree = null;
let premiere = true;

const entrer = () => {
    entree?.revert();
    entree = null;
    // Script arrivé après la lecture : le contenu ne clignote pas.
    const tard = premiere && performance.now() > 1500;
    premiere = false;

    if (tard) {
        return;
    }

    entree = gsap.matchMedia();
    entree.add('(prefers-reduced-motion: no-preference)', () => {
        const blocs = [...document.querySelectorAll('.fi-main .fi-header, .fi-main .fi-section:not(.fi-section .fi-section), .fi-main .fi-ta-ctn, .fi-main .fi-wi-widget')]
            .filter((bloc) => bloc.getBoundingClientRect().top < window.innerHeight && ! bloc.contains(document.activeElement)).slice(0, 8);

        if (blocs.length) {
            gsap.from(blocs, { y: 14, opacity: 0, duration: 0.4, stagger: 0.05, ease: 'power2.out', clearProps: 'transform,opacity' });
        }
    });
};

document.addEventListener('livewire:navigated', entrer);
