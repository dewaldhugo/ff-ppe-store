import "./bootstrap";
import { initVideoHeroes } from "./video-hero";
import { initCookieConsent } from "./cookie-consent";

// The home hero's background video (<x-video-hero>). This store uses full page loads (no wire:navigate, no Turbo),
// so one start-up call is enough; the module's destroy function is there for a navigation library.
document.addEventListener("DOMContentLoaded", () => initVideoHeroes());

// The cookie consent banner and the Cookie Policy page's "Manage cookie preferences" control.
document.addEventListener("DOMContentLoaded", () => initCookieConsent());

// Static images (the home hero in resources/images/hero) are built by Vite, so they
// get a hashed URL and a manifest entry.
import.meta.glob(["../images/**"]);

// Home page sections fade up as they scroll into view (.reveal in resources/css/app.css). It runs whatever the visitor's "reduce motion"
// setting says, by the owner's decision. Without IntersectionObserver nothing is hidden, so the page is never left blank.
(function revealSections() {
    if (!('IntersectionObserver' in window)) {
        return;
    }

    const sections = document.querySelectorAll(
        [
            'industries', 'categories', 'health-check', 'brands', 'bestsellers', 'products', 'featured', 'video', 'guides', 'testimonials', 'recent',
        ].map((name) => `[data-home-${name}]`).join(','),
    );

    if (sections.length === 0) {
        return;
    }

    const observer = new IntersectionObserver((entries) => {
        entries.forEach((entry) => {
            if (entry.isIntersecting) {
                entry.target.classList.add('is-revealed');
                observer.unobserve(entry.target);
            }
        });
    }, { threshold: 0.05, rootMargin: '0px 0px -6% 0px' });

    sections.forEach((section) => {
        section.classList.add('reveal');
        observer.observe(section);
    });
})();

// The home hero heading types itself out, one letter at a time, with a caret that goes when it is done. The full heading stays in
// the page for search engines and screen readers (a visually hidden copy), and an invisible copy holds the heading's space so
// nothing moves while it types. Without JavaScript the heading is simply there. Like the slideshow and the reveals, it runs
// whatever the visitor's "reduce motion" setting says, by the owner's decision.
(function typeHeroHeading() {
    const heading = document.querySelector('[data-hero-heading]');

    if (!heading) {
        return;
    }

    const text = (heading.textContent || '').trim();

    if (text === '') {
        return;
    }

    const readable = document.createElement('span');
    readable.className = 'sr-only';
    readable.textContent = text;

    const visual = document.createElement('span');
    visual.setAttribute('aria-hidden', 'true');
    visual.className = 'relative block';

    const ghost = document.createElement('span');
    ghost.className = 'invisible';
    ghost.textContent = text;

    const typed = document.createElement('span');
    typed.className = 'absolute inset-0';
    typed.dataset.heroTyped = '';

    const caret = document.createElement('span');
    caret.className = 'hero-caret';

    visual.append(ghost, typed);
    heading.replaceChildren(readable, visual);

    const characters = Array.from(text);
    let shown = 0;

    const step = () => {
        shown += 1;
        typed.textContent = characters.slice(0, shown).join('');
        typed.append(caret);

        if (shown < characters.length) {
            window.setTimeout(step, 45);
        } else {
            window.setTimeout(() => caret.remove(), 1500);
        }
    };

    window.setTimeout(step, 400);
})();
