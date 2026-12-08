<?php

declare(strict_types=1);

// The back to top button, fixed at the bottom right of every storefront page.

it('puts a labelled back to top button on storefront pages', function (): void {
    $html = $this->get(route('home'))->assertOk()->getContent();

    preg_match('#<button.*?data-back-to-top.*?>\s*<svg#s', $html, $button);

    expect($button[0] ?? '')->toContain('aria-label="Back to top"')
        ->toContain('fixed')->toContain('right-4')->toContain('bottom-4')
        ->toContain('x-show="shown"')->toContain('x-cloak')
        ->toContain("behavior: 'smooth'");
});

it('is on the about page too, and sits above the compare bar while products are ticked', function (): void {
    $html = $this->get(route('about'))->assertOk()->getContent();

    expect($html)->toContain('data-back-to-top')
        ->and($html)->toContain("compare > 0 ? 'bottom-20'");
});
