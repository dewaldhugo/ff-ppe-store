<?php

declare(strict_types=1);
use App\Domain\Catalogue\Urls\CategoryUrl;

function industryRow(string $html): string
{
    preg_match('#<section[^>]*data-industry-row.*?</section>#s', $html, $row);

    return $row[0] ?? '';
}

function industryCss(): string
{
    return (string) file_get_contents(resource_path('css/app.css'));
}

it('shows every industry as a card in a labelled region', function (): void {
    $row = industryRow($this->get(route('home'))->assertOk()->getContent());

    expect($row)->toContain('aria-label="Industries we supply"')
        ->and(substr_count($row, 'data-industry-card'))->toBe(14);

    foreach (['Industry', 'Logistics', 'Construction', 'Medical', 'Uniform', 'Food &amp; beverages', 'Catering', 'Tactical', 'Assembly', 'Automotive', 'Chemical', 'Cleaning', 'Mining', 'Oil &amp; Gas'] as $label) {
        expect($row)->toContain('>'.$label.'</a>');
    }
});

it('repeats the list once for a seamless loop, and hides the repeat from assistive technology', function (): void {
    $row = industryRow($this->get(route('home'))->assertOk()->getContent());

    preg_match_all('#<li[^>]*data-industry-clone[^>]*>#', $row, $clones);

    expect($clones[0])->toHaveCount(14);

    foreach ($clones[0] as $clone) {
        expect($clone)->toContain('aria-hidden="true"')->not->toContain('data-industry-card');
    }

    // One copy must be exactly half the track, so each card carries its own margin and the track has no flex gap.
    preg_match('#<ul[^>]*data-industry-track[^>]*>#', $row, $track);

    expect($track[0])->toContain('industry-row-track')->not->toContain('gap-')
        ->and($row)->toContain('mr-3');
});

it('drifts by CSS alone, with no buttons, scripts or timers', function (): void {
    $row = industryRow($this->get(route('home'))->assertOk()->getContent());
    $source = (string) file_get_contents(resource_path('views/components/industry-slider.blade.php'));

    expect($row)->not->toContain('<button')
        ->and($row)->not->toContain('x-data')
        ->and($row)->not->toContain('<script')
        ->and($source)->not->toContain('setInterval')
        ->and($source)->not->toContain('setTimeout');
});

it('slides by one copy at a steady speed, does not pause on hover, and keeps moving for everyone, with no scrollbar', function (): void {
    $css = industryCss();

    preg_match('#@keyframes industry-drift\s*\{\s*to\s*\{\s*transform:\s*translateX\(-50%\);#', $css, $keyframes);
    preg_match('#\.industry-row-track\s*\{[^}]*animation:\s*industry-drift\s+(\d+)s\s+linear\s+infinite#', $css, $animation);
    preg_match('#\.industry-row\s*\{([^}]*)\}#', $css, $row);

    expect($keyframes)->not->toBeEmpty()
        // Linear, so the speed never changes; slow enough to read (a full loop takes over a minute).
        ->and((int) ($animation[1] ?? 0))->toBeGreaterThanOrEqual(60)
        // The pointer does not stop it (a hover frames the card and shows an arrow instead); a link with keyboard focus does.
        ->and($css)->not->toContain('.industry-row:hover')
        ->and($css)->toContain('.industry-row:focus-within .industry-row-track')
        ->and($css)->toContain('animation-play-state: paused')
        // Like the home hero slideshow, it ignores "reduce motion": no fallback that shows a scrollbar.
        ->and($css)->not->toContain('[data-industry-clone]')
        ->and($row[1] ?? '')->toContain('overflow: hidden')
        ->and($row[1] ?? '')->not->toContain('overflow-x: auto');
});

it('fills the page container, not the full width of the page', function (): void {
    $html = $this->get(route('home'))->assertOk()->getContent();
    $source = (string) file_get_contents(resource_path('views/components/industry-slider.blade.php'));

    preg_match('#<section[^>]*data-industry-row[^>]*>\s*<div class="([^"]*)"#', $html, $wrapper);

    // The container is the first element inside the section, and the clipping row sits inside it.
    expect($wrapper[1] ?? '')->toContain('mx-auto')
        ->and(strpos($source, '<x-ui.container>'))->toBeLessThan(strpos($source, 'class="industry-row"'));
});

it('keeps each photo lazy, sized and decorative', function (): void {
    $row = industryRow($this->get(route('home'))->assertOk()->getContent());

    preg_match_all('#<img[^>]*>#', $row, $images);

    expect($images[0])->toHaveCount(28);

    foreach ($images[0] as $image) {
        expect($image)->toContain('alt=""')
            ->toContain('loading="lazy"')
            ->toContain('width="240"')
            ->toContain('height="224"');
    }
});

it('puts no text over the photos', function (): void {
    $row = industryRow($this->get(route('home'))->assertOk()->getContent());
    $source = (string) file_get_contents(resource_path('views/components/industry-slider.blade.php'));

    preg_match_all('#<a\s[^>]*data-industry-link[^>]*>(.*?)</a>#s', $row, $links);

    expect($links[1])->toHaveCount(28)
        ->and($source)->not->toContain('from-brand-charcoal')
        ->and($source)->not->toContain('bg-linear-to-t');

    foreach ($links[1] as $inside) {
        expect($inside)->toContain('<picture>')->not->toContain('<p ')->not->toContain('<p>')->not->toContain('<svg');
    }
});

it('puts a button under each photo that links to the search filtered by that industry', function (): void {
    $row = industryRow($this->get(route('home'))->assertOk()->getContent());

    $industries = ['Industry', 'Logistics', 'Construction', 'Medical', 'Uniform', 'Food & beverages', 'Catering', 'Tactical', 'Assembly', 'Automotive', 'Chemical', 'Cleaning', 'Mining', 'Oil & Gas'];

    preg_match_all('#<li[^>]*data-industry-card[^>]*>.*?</a>\s*<a\s([^>]*data-industry-button[^>]*)>(.*?)</a>#s', $row, $buttons, PREG_SET_ORDER);

    expect($buttons)->toHaveCount(14);

    foreach ($industries as $index => $label) {
        // The same address the product page's industry links use: /search?industry[]=Label. Uniform is the exception: it links to Apparel.
        $address = $label === 'Uniform' ? app(CategoryUrl::class)->forHandle('apparel') : route('search', ['industry' => [$label]]);

        expect($buttons[$index][1])->toContain('href="'.$address.'"')
            ->toContain('bg-brand-teal')->toContain('w-full')->toContain('mt-3')
            ->and($buttons[$index][2])->toBe(htmlspecialchars($label, ENT_QUOTES));
    }
});
it('keeps the repeated cards out of the tab order and out of assistive technology', function (): void {
    $row = industryRow($this->get(route('home'))->assertOk()->getContent());

    preg_match_all('#<li[^>]*data-industry-clone[^>]*>\s*<a\s([^>]*)>#', $row, $links);

    expect($links[1])->toHaveCount(14);

    foreach ($links[1] as $link) {
        // The copy is aria-hidden, so its links must not take focus either.
        expect($link)->toContain('tabindex="-1"')->toContain('data-industry-link')->not->toContain('aria-label=');
    }

    preg_match_all('#<a\s[^>]*data-industry-button[^>]*>#', $row, $buttons);

    expect($buttons[0])->toHaveCount(28);

    foreach (array_slice($buttons[0], 14) as $button) {
        expect($button)->toContain('tabindex="-1"');
    }

    foreach (array_slice($buttons[0], 0, 14) as $button) {
        expect($button)->not->toContain('tabindex');
    }
});

it('does not style the photo on hover, and sets the link up as the peer of the button below', function (): void {
    $row = industryRow($this->get(route('home'))->assertOk()->getContent());

    preg_match_all('#<a\s[^>]*data-industry-link[^>]*>#', $row, $links);
    preg_match_all('#<img[^>]*>#', $row, $images);

    expect($links[0])->toHaveCount(28);

    foreach ($links[0] as $link) {
        // The link is the peer the button follows on hover, clips what sticks out to the rounded card, and is decoration (the button below is the real link).
        expect($link)->toContain('peer')->toContain('relative')->toContain('overflow-hidden')->toContain('rounded-lg')
            ->toContain('aria-hidden="true"')->toContain('tabindex="-1"');
    }

    foreach ($images[0] as $image) {
        // The photo stays as it is: no scale, no transition.
        expect($image)->not->toContain('scale-')->not->toContain('transition')->not->toContain('duration-')->not->toContain('group-hover:');
    }
});

it('shows the button hover colour when the photo is hovered, with no frame on the photo', function (): void {
    $row = industryRow($this->get(route('home'))->assertOk()->getContent());

    preg_match_all('#<a\s[^>]*data-industry-button[^>]*>#', $row, $buttons);

    expect($row)->not->toContain('data-industry-ring')->not->toContain('ring-')
        ->and($buttons[0])->toHaveCount(28);

    foreach ($buttons[0] as $button) {
        expect($button)->toContain('peer-hover:bg-brand-navy');
    }
});

it('links the Uniform card to the Apparel category and the other cards to the industry filter', function (): void {
    $row = industryRow($this->get(route('home'))->assertOk()->getContent());

    preg_match('#<a[^>]*href="([^"]*)"[^>]*data-industry-button[^>]*>\s*Uniform\s*</a>#s', $row, $uniform);
    preg_match('#<a[^>]*href="([^"]*)"[^>]*data-industry-button[^>]*>\s*Construction\s*</a>#s', $row, $construction);

    expect(html_entity_decode($uniform[1] ?? ''))->toBe(app(CategoryUrl::class)->forHandle('apparel'))
        ->and(html_entity_decode($construction[1] ?? ''))->toBe(route('search', ['industry' => ['Construction']]));
});
