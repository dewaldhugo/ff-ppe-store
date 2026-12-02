import "./bootstrap";
import { initVideoHeroes } from "./video-hero";

// The home hero's background video (<x-video-hero>). This store uses full page loads (no wire:navigate, no Turbo),
// so one start-up call is enough; the module's destroy function is there for a navigation library.
document.addEventListener("DOMContentLoaded", () => initVideoHeroes());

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
            'industries', 'categories', 'health-check', 'brands', 'products', 'featured', 'video', 'guides', 'testimonials', 'recent',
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
