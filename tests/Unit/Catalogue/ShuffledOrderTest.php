<?php

declare(strict_types=1);

use App\Domain\Catalogue\Search\ShuffledOrder;

it('gives the same order for the same seed and a different one for another seed', function (): void {
    $ids = range(1, 60);

    expect(ShuffledOrder::sort($ids, 7))->toBe(ShuffledOrder::sort($ids, 7))
        ->and(ShuffledOrder::sort($ids, 7))->not->toBe(ShuffledOrder::sort($ids, 8))
        ->and(ShuffledOrder::sort($ids, 7))->not->toBe($ids);
});

it('returns the same products, each once', function (): void {
    $ids = [5, 9, 12, 40, 41, 77];
    $sorted = ShuffledOrder::sort($ids, 123);

    expect($sorted)->toHaveCount(6)->and(collect($sorted)->sort()->values()->all())->toBe($ids);
});

it('keeps the relative order of the products that are left when others are filtered out', function (): void {
    $all = range(1, 80);
    $order = ShuffledOrder::sort($all, 99);
    $subset = array_values(array_filter($all, fn (int $id): bool => $id % 3 === 0));

    expect(ShuffledOrder::sort($subset, 99))->toBe(array_values(array_filter($order, fn (int $id): bool => $id % 3 === 0)));
});

it('handles an empty list', function (): void {
    expect(ShuffledOrder::sort([], 1))->toBe([]);
});
