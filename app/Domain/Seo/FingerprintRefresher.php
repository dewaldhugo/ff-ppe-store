<?php

declare(strict_types=1);

namespace App\Domain\Seo;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Lunar\Models\Product;

/**
 * Recalculates the content hash of every product and moves `content_modified_at` only when the hash changed.
 *
 * It reads the products as they are in the database, so it does not matter how a row got there: the vendor import writes
 * straight to the tables and fires no model events, and nothing here listens for any. A product with no row yet gets its
 * hash and `content_modified_at` = its `created_at`, so on the first run every product starts with a stable date rather
 * than today (and a product that is later published or changed gets a real one).
 *
 * @phpstan-type Counts array{new: int, changed: int, unchanged: int, removed: int}
 */
final class FingerprintRefresher
{
    public function __construct(private readonly ContentFingerprint $fingerprints) {}

    /**
     * @return Counts
     */
    public function run(int $chunk = 200): array
    {
        $type = (new Product)->getMorphClass();
        $counts = ['new' => 0, 'changed' => 0, 'unchanged' => 0, 'removed' => 0];
        $now = Carbon::now();

        Product::query()
            ->with(ContentFingerprint::RELATIONS)
            ->chunkById($chunk, function ($products) use ($type, $now, &$counts): void {
                $existing = DB::table('seo_fingerprints')
                    ->where('fingerprintable_type', $type)
                    ->whereIn('fingerprintable_id', $products->modelKeys())
                    ->pluck('content_hash', 'fingerprintable_id');

                $rows = [];

                foreach ($products as $product) {
                    $hash = $this->fingerprints->forProduct($product);
                    $known = $existing->has($product->id);
                    $previous = $existing->get($product->id);

                    if ($known && $previous === $hash) {
                        $counts['unchanged']++;

                        continue;
                    }

                    // No hash on record (a new product, or a row that never got one) keeps the stable date; only a real
                    // change from a known hash moves it to now.
                    $changed = $known && $previous !== null;
                    $counts[$changed ? 'changed' : 'new']++;

                    $rows[] = [
                        'fingerprintable_type' => $type,
                        'fingerprintable_id' => $product->id,
                        'content_hash' => $hash,
                        'content_modified_at' => $changed ? $now : ($product->created_at ?? $now),
                        'created_at' => $now,
                        'updated_at' => $now,
                    ];
                }

                if ($rows === []) {
                    return;
                }

                // A row that exists keeps its own created_at.
                DB::table('seo_fingerprints')->upsert(
                    $rows,
                    ['fingerprintable_type', 'fingerprintable_id'],
                    ['content_hash', 'content_modified_at', 'updated_at'],
                );
            });

        $counts['removed'] = $this->removeOrphans($type);

        return $counts;
    }

    /**
     * Rows of products that no longer exist (hard or soft deleted).
     */
    private function removeOrphans(string $type): int
    {
        $products = (new Product)->getTable();

        return DB::table('seo_fingerprints')
            ->where('fingerprintable_type', $type)
            ->whereNotExists(function ($query) use ($products): void {
                $query->selectRaw('1')
                    ->from($products)
                    ->whereColumn($products.'.id', 'seo_fingerprints.fingerprintable_id')
                    ->whereNull($products.'.deleted_at');
            })
            ->delete();
    }
}
