<?php

declare(strict_types=1);

namespace App\Domain\VendorSync\Blackrock;

/**
 * Builds the page record of a product that the brand's website has no page for, from Rodo's web shop data of its SKUs
 * (`BlackrockRodoProduct`). The record has the shape of a website page (`BlackrockPage`), so the mapper, the picture sync and the
 * specification PDF sync read it the same way; `source` says it came from the shop, and it has no feature labels (the shop gives none).
 *
 * The SKU is the identity, so there is no guessing which product it is. A SKU's record is still refused when both sides state a
 * barcode and they differ. The text comes from the first SKU that has some (it is the same for every size). The pictures are those of
 * one SKU of each colour, the first that has any (the sizes show the same shoe), up to `max_images_per_colour`, named after that SKU
 * so the mapper places them on the colour of its SKUs.
 */
final class BlackrockRodoPage
{
    /**
     * @param  list<array<string, mixed>>  $rows  The product's price list rows (item, barcode, colour).
     * @param  array<string, array<string, mixed>>  $shop  Snapshot records by SKU.
     * @param  array<string, mixed>  $config  The `vendorsync.blackrock` config.
     * @return array{page: ?array<string, mixed>, issue: ?string}
     */
    public static function compose(array $rows, array $shop, array $config): array
    {
        usort($rows, fn (array $a, array $b): int => strcmp((string) $a['item'], (string) $b['item']));

        $valid = [];
        $issue = null;

        foreach ($rows as $row) {
            $record = $shop[(string) $row['item']] ?? null;

            if (! is_array($record)) {
                continue;
            }

            $barcode = trim((string) ($row['barcode'] ?? ''));
            $codes = array_map(strval(...), (array) ($record['barcodes'] ?? []));

            if ($barcode !== '' && $codes !== [] && ! in_array($barcode, $codes, true)) {
                $issue ??= "Rodo's record of {$row['item']} has the barcode ".implode(', ', $codes)." and the price list has {$barcode}";

                continue;
            }

            $valid[(string) $row['item']] = $record;
        }

        if ($valid === []) {
            return ['page' => null, 'issue' => $issue];
        }

        $text = null;
        $sheet = null;
        $video = null;

        foreach ($valid as $record) {
            $text ??= ($record['description'] ?? null) !== null || ($record['bullets'] ?? []) !== [] ? $record : null;
            $sheet ??= is_string($record['spec_url'] ?? null) && $record['spec_url'] !== '' ? $record['spec_url'] : null;
            $video ??= is_string($record['video'] ?? null) && $record['video'] !== '' ? $record['video'] : null;
        }

        $first = (string) array_key_first($valid);
        $limit = max(1, (int) ($config['rodo']['max_images_per_colour'] ?? 8));
        $images = [];
        $done = [];

        foreach ($rows as $row) {
            $item = (string) $row['item'];
            $colour = mb_strtolower(trim((string) ($row['colour'] ?? '')));

            if (isset($done[$colour]) || ! isset($valid[$item]) || ($valid[$item]['images'] ?? []) === []) {
                continue;
            }

            $done[$colour] = true;

            foreach (array_slice((array) $valid[$item]['images'], 0, $limit) as $index => $image) {
                $images[] = [
                    'url' => (string) $image['url'],
                    'name' => sprintf('%s_%02d', $item, $index + 1),
                    'fallback' => $image['fallback'] ?? null,
                ];
            }
        }

        return [
            'page' => [
                'source' => 'rodo',
                'url' => null,
                'slug' => 'rodo-'.$first,
                'category' => null,
                'title' => self::title((string) ($valid[$first]['title'] ?? '')),
                'code' => null,
                'size_range' => null,
                'rating' => $text['rating'] ?? null,
                'description' => $text['description'] ?? null,
                'bullets' => $text['bullets'] ?? [],
                'features' => [],
                'images' => $images,
                'spec_url' => $sheet,
                'video' => $video,
                'fetched_at' => $valid[$first]['fetched_at'] ?? null,
            ],
            'issue' => null,
        ];
    }

    /** The shop's title without the brand in front and the size at the end (`Blackrock Gibson Safety Shoes - size 3`). */
    private static function title(string $title): string
    {
        $title = (string) preg_replace('/\s+-\s+(?:[A-Za-z ]+\s)?size\s+.*$/i', '', $title);

        return trim((string) preg_replace('/^Blackrock\s+/i', '', $title));
    }
}
