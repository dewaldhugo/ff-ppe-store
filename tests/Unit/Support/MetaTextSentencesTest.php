<?php

declare(strict_types=1);

use App\Support\MetaText;

it('keeps as many whole sentences as fit', function (): void {
    $text = "One short sentence. Another one here.\n\nA third that will not fit in the limit we set.";

    expect(MetaText::sentences($text, 40))->toBe('One short sentence. Another one here.')
        ->and(MetaText::sentences($text, 25))->toBe('One short sentence.');
});

it('truncates at a word boundary when even the first sentence is too long', function (): void {
    expect(MetaText::sentences('This single sentence is much longer than the limit allows for it.', 30))->toEndWith('…')
        ->and(mb_strlen(MetaText::sentences('This single sentence is much longer than the limit allows for it.', 30)))->toBeLessThanOrEqual(30);
});
