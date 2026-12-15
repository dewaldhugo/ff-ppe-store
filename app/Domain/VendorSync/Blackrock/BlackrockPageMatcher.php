<?php

declare(strict_types=1);

namespace App\Domain\VendorSync\Blackrock;

/**
 * Finds the website page of a price list product. Pure: it is given the saved pages.
 *
 * The website names a product differently from the price list (`Glide ESD Safety Trainer` against `Glide Trainer`, `Hi-vis Long
 * Sleeve Jerkin Vest` against `Hi-Vis Long Sleeve Waistcoat`), so the name cannot find a page. What can is the page's product
 * code, which is the front of its SKUs (`CF10` for `CF1002` to `CF1015`, `FFJEC` for `FFJECM` to `FFJECXXL`, `4210200` for exactly
 * that SKU). A code matches a SKU when the SKU is the code or the code followed by a size (one or two digits, or a garment size),
 * which keeps `CF10` off the `CF10208` of another product. The page that covers most of a product's SKUs wins, and the name only has to agree loosely: the page and the product
 * must share a word that says what it is (a word like `boot` or `glove` does not count), or the pair is reported, not trusted.
 *
 * A page with no code can only be matched by its exact name, and not when it states a code that none of the SKUs start with.
 * A match that is not clear (two pages tie, names that share nothing, an override naming a page that is not saved) is returned
 * as an issue, with no page: enrichment never decides a product on a guess, and it never blocks an import.
 */
final readonly class BlackrockPageMatcher
{
    /** Words that do not say which product it is. */
    private const array GENERIC = [
        'a', 'and', 'for', 'of', 'the', 'with', 'without', 'safety', 'work', 'boot', 'boots', 'shoe', 'shoes', 'trainer', 'trainers', 'hiker',
        'hikers', 'glove', 'gloves', 'composite', 'waterproof', 'disposable', 'packaged', 'pack', 'pair', 'pairs', 'vis', 'hi',
    ];

    /** What follows a code in a SKU: a size of one or two digits (`02`, `13`) or a garment size (`M`, `XL`, `2XL`). */
    private const string SIZE_SUFFIX = '/^(?:\d{1,2}|XXS|XS|S|M|L|XL|XXL|[2-6]XL)$/i';

    /**
     * @param  array<string, array<string, mixed>>  $pages  Snapshot records by page slug.
     * @param  array<string, string|false>  $overrides  Product external ID to page slug, or false for no page.
     */
    public function __construct(private array $pages, private array $overrides = []) {}

    /**
     * @param  list<string>  $items  The product's SKUs (price list item numbers).
     * @return array{page: ?array<string, mixed>, by: ?string, issue: ?string}
     */
    public function match(string $externalId, string $stem, array $items): array
    {
        if (array_key_exists($externalId, $this->overrides)) {
            $slug = $this->overrides[$externalId];

            if ($slug === false) {
                return $this->none();
            }

            return isset($this->pages[$slug])
                ? ['page' => $this->pages[$slug], 'by' => 'override', 'issue' => null]
                : $this->none("the override names the page '{$slug}', which is not in the snapshot");
        }

        $coverage = [];

        foreach ($this->pages as $slug => $page) {
            $covered = $this->covered((string) ($page['code'] ?? ''), $items);

            if ($covered > 0) {
                $coverage[$slug] = $covered / max(1, count($items));
            }
        }

        if ($coverage !== []) {
            return $this->byCode($coverage, $stem);
        }

        return $this->byName($stem);
    }

    /**
     * @param  array<string, float>  $coverage
     * @return array{page: ?array<string, mixed>, by: ?string, issue: ?string}
     */
    private function byCode(array $coverage, string $stem): array
    {
        arsort($coverage);
        $best = (float) reset($coverage);
        $top = array_keys(array_filter($coverage, fn (float $value): bool => $value === $best));

        if (count($top) > 1) {
            return $this->none('the product code of '.count($top).' pages fits equally ('.implode(', ', $top).')');
        }

        $slug = $top[0];
        $page = $this->pages[$slug];

        if (! $this->sharesAWord($stem, (string) ($page['title'] ?? ''))) {
            return $this->none("the product code {$page['code']} fits the page '{$slug}', but its name '{$page['title']}' has nothing in common with '{$stem}'");
        }

        return ['page' => $page, 'by' => 'code', 'issue' => null];
    }

    /**
     * @return array{page: ?array<string, mixed>, by: ?string, issue: ?string}
     */
    private function byName(string $stem): array
    {
        $same = array_filter($this->pages, fn (array $page): bool => $this->words((string) ($page['title'] ?? '')) === $this->words($stem));

        if (count($same) !== 1) {
            return $this->none();
        }

        $slug = (string) array_key_first($same);
        $page = $same[$slug];

        if (($page['code'] ?? null) !== null) {
            return $this->none("the page '{$slug}' has the name but its product code {$page['code']} fits none of the SKUs");
        }

        return ['page' => $page, 'by' => 'name', 'issue' => null];
    }

    /**
     * How many of the SKUs the code stands for: the SKU is the code, or the code and a size of one or two digits.
     *
     * @param  list<string>  $items
     */
    private function covered(string $code, array $items): int
    {
        if ($code === '') {
            return 0;
        }

        $count = 0;

        foreach ($items as $item) {
            if (self::belongsTo($code, $item)) {
                $count++;
            }
        }

        return $count;
    }

    /** Whether a SKU is a code, or a code and a size. */
    public static function belongsTo(string $code, string $sku): bool
    {
        return $code !== '' && ($sku === $code || (str_starts_with($sku, $code) && preg_match(self::SIZE_SUFFIX, substr($sku, strlen($code))) === 1));
    }

    private function sharesAWord(string $a, string $b): bool
    {
        $shared = array_intersect($this->words($a), $this->words($b));

        return array_diff($shared, self::GENERIC) !== [];
    }

    /**
     * @return list<string> The lower case words of a name, sorted, so two names compare whatever their order.
     */
    private function words(string $name): array
    {
        $words = preg_split('/[^a-z0-9]+/', mb_strtolower($name), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        sort($words);

        return array_values(array_unique($words));
    }

    /**
     * @return array{page: null, by: null, issue: ?string}
     */
    private function none(?string $issue = null): array
    {
        return ['page' => null, 'by' => null, 'issue' => $issue];
    }
}
