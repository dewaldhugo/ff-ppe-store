<?php

declare(strict_types=1);

use App\Support\MetaText;

it('gives every static content and policy page its own canonical link', function (array $route): void {
    $url = route(...$route);

    $this->get($url)->assertOk()->assertSee('<link rel="canonical" href="'.e($url).'">', false);
})->with([
    [['home']], [['shop']], [['about']], [['contact']], [['wear-trials']], [['size-guide']],
    [['technical-features']], [['videos']], [['tiger-grip']],
    [['terms']], [['privacy']], [['cookies']], [['accessibility']], [['delivery']], [['returns']],
]);

it('truncates text at a word boundary with an ellipsis, and leaves short text alone', function (): void {
    expect(MetaText::truncate('Short text', 160))->toBe('Short text')
        ->and(MetaText::truncate('  Trims the ends  ', 160))->toBe('Trims the ends');

    $long = 'This sentence is deliberately long enough that it will need to be cut down to a sensible length for a title tag';
    $truncated = MetaText::truncate($long, 40);

    expect(mb_strlen($truncated))->toBeLessThanOrEqual(40)
        ->and($truncated)->toEndWith('…')
        ->and($long)->toStartWith(rtrim($truncated, '…'));
});
