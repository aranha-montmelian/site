const nav = document.querySelector('[data-nav]');
const toggle = nav?.querySelector('[data-nav-toggle]');

toggle?.addEventListener('click', () => {
    const open = toggle.getAttribute('aria-expanded') !== 'true';
    toggle.setAttribute('aria-expanded', String(open));
    nav.toggleAttribute('data-open', open);
});

// En-tête : se resserre dès qu'on a quitté le haut de la page.
const header = document.querySelector('.header');
const onScroll = () => header?.toggleAttribute('data-scrolled', window.scrollY > 8);
onScroll();
window.addEventListener('scroll', onScroll, { passive: true });

// Apparition au défilement. Seuls les éléments encore hors de l'écran sont masqués : ce qui est déjà
// visible au chargement ne clignote jamais. Les éléments qui entrent ensemble apparaissent en cascade.
const REVEAL = '.section h2, .section .lead, .legend, .day, .card, .instagram a, .section__more, .cta-band .actions, .notes, .split > img, .legal';
const calm = window.matchMedia('(prefers-reduced-motion: reduce)').matches;

if (!calm && 'IntersectionObserver' in window) {
    const observer = new IntersectionObserver((entries) => {
        entries
            .filter((entry) => entry.isIntersecting)
            .forEach((entry, index) => {
                entry.target.style.setProperty('--delai', `${Math.min(index, 6) * 80}ms`);
                entry.target.classList.add('is-visible');
                observer.unobserve(entry.target);
            });
    }, { rootMargin: '0px 0px -8% 0px' });

    document.querySelectorAll(REVEAL).forEach((element) => {
        if (element.getBoundingClientRect().top > window.innerHeight) {
            element.classList.add('reveal');
            observer.observe(element);
        }
    });
}
