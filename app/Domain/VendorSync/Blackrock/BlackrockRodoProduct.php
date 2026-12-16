<?php

declare(strict_types=1);

namespace App\Domain\VendorSync\Blackrock;

/**
 * Reads one product of Rodo's own web shop (rodo.co.uk) into the snapshot record that `vendorsync:blackrock-rodo` saves. Pure: it
 * gets one entry of the shop's product data (`data.catalog.products.products[]`).
 *
 * Rodo is the brand's owner and has authorised the use of its website content. Its product is one SKU (one colour and one size), so a
 * snapshot record is per SKU:
 *
 *   ['sku', 'title', 'description' (plain text, paragraphs split by a blank line), 'bullets' (the list under it), 'rating' (the
 *    bullet that states the footwear standard, or null), 'barcodes', 'images' => [['url' (1024 px), 'name', 'fallback' (400 px)]],
 *    'spec_url' (the product data sheet PDF, never the CE or UKCA declaration or the user information sheet), 'video', 'fetched_at']
 *
 * A product the shop says does not exist, or with no id, gives null.
 */
final class BlackrockRodoProduct
{
    /**
     * @param  array<string, mixed>  $product
     * @return ?array<string, mixed>
     */
    public static function parse(array $product, string $base): ?array
    {
        $sku = trim((string) ($product['id'] ?? ''));

        if ($sku === '' || ($product['exists'] ?? true) === false) {
            return null;
        }

        $base = rtrim($base, '/');
        [$description, $bullets] = self::text((string) ($product['description'] ?? ''));
        $rating = null;
        $kept = [];

        foreach ($bullets as $bullet) {
            if ($rating === null && preg_match('/\bEN\s*(?:ISO\s*)?2034[4-7]\b/i', $bullet) === 1) {
                $rating = trim((string) preg_replace('/^(?:conforms to|rating)\s+/i', '', $bullet));

                continue;
            }

            $kept[] = $bullet;
        }

        $media = (array) ($product['media'] ?? []);

        return [
            'sku' => $sku,
            'title' => self::clean((string) ($product['title'] ?? '')),
            'description' => $description,
            'bullets' => $kept,
            'rating' => $rating,
            'barcodes' => array_values(array_filter(array_map(
                fn (mixed $code): string => trim((string) (is_array($code) ? ($code['code'] ?? '') : $code)),
                (array) ($product['barCodes'] ?? []),
            ), fn (string $code): bool => $code !== '')),
            'images' => self::images($media, $base),
            'spec_url' => self::dataSheet((array) ($product['attachments'] ?? []), $base),
            'video' => self::video($media),
        ];
    }

    /**
     * The description and the list of a product: the text before the first list is the description, each `<li>` is a bullet.
     * Pasted styles, scripts and tags are dropped, and a line break is a paragraph break.
     *
     * @return array{0: ?string, 1: list<string>}
     */
    private static function text(string $html): array
    {
        $html = (string) preg_replace('#<(style|script)\b.*?</\1>#is', '', $html);
        $bullets = [];

        if (preg_match_all('#<li\b[^>]*>(.*?)</li>#is', $html, $matches) > 0) {
            foreach ($matches[1] as $item) {
                $bullet = self::clean(strip_tags($item));

                if ($bullet !== '') {
                    $bullets[mb_strtolower($bullet)] = $bullet;
                }
            }
        }

        $intro = (string) preg_split('#<(?:ul|ol|li)\b#i', $html, 2)[0];
        $intro = (string) preg_replace('#<(?:br|/p|/div|/h[1-6])\b[^>]*>#i', "\n", $intro);
        $paragraphs = [];

        foreach (preg_split('/\n\s*\n|\n/', html_entity_decode(strip_tags($intro), ENT_QUOTES | ENT_HTML5, 'UTF-8')) ?: [] as $line) {
            $line = self::clean($line);

            if ($line !== '') {
                $paragraphs[] = $line;
            }
        }

        return [$paragraphs === [] ? null : implode("\n\n", $paragraphs), array_values($bullets)];
    }

    /**
     * The shop's pictures in the order of their number (`sf0303_01.jpg` before `sf0303_02.jpg`; the shop lists some backwards),
     * 1024 px each with the 400 px copy as the fallback. A label or a thumbnail is not a product picture.
     *
     * @param  list<mixed>  $media
     * @return list<array{url: string, name: string, fallback: ?string}>
     */
    private static function images(array $media, string $base): array
    {
        $images = [];

        foreach ($media as $item) {
            $large = is_array($item) ? trim((string) ($item['large'] ?? '')) : '';

            if ($large === '' || preg_match('#/([^/?\#]+)\.(?:jpe?g|png|webp)$#i', $large, $file) !== 1 || preg_match('/label|thumb/i', $file[1]) === 1) {
                continue;
            }

            $medium = trim((string) ($item['medium'] ?? ''));
            $images[$large] = [
                'url' => self::absolute($large, $base),
                'name' => $file[1],
                'fallback' => $medium !== '' ? self::absolute($medium, $base) : null,
                'order' => preg_match('/_(\d+)$/', $file[1], $number) === 1 ? (int) $number[1] : PHP_INT_MAX,
            ];
        }

        uasort($images, fn (array $a, array $b): int => $a['order'] <=> $b['order']);

        return array_values(array_map(fn (array $image): array => ['url' => $image['url'], 'name' => $image['name'], 'fallback' => $image['fallback']], $images));
    }

    /**
     * @param  list<mixed>  $attachments
     */
    private static function dataSheet(array $attachments, string $base): ?string
    {
        foreach ($attachments as $attachment) {
            $title = is_array($attachment) ? (string) ($attachment['title'] ?? '') : '';
            $url = is_array($attachment) ? trim((string) ($attachment['url'] ?? '')) : '';

            if ($url !== '' && preg_match('/product data sheet/i', $title) === 1 && preg_match('/\.pdf$/i', $url) === 1) {
                return self::absolute(str_replace(' ', '%20', $url), $base);
            }
        }

        return null;
    }

    /**
     * @param  list<mixed>  $media
     */
    private static function video(array $media): ?string
    {
        foreach ($media as $item) {
            $url = is_array($item) ? trim((string) ($item['url'] ?? '')) : '';

            if (preg_match('#^https://#i', $url) === 1) {
                return $url;
            }
        }

        return null;
    }

    private static function absolute(string $url, string $base): string
    {
        return preg_match('#^https?://#i', $url) === 1 ? $url : $base.'/'.ltrim($url, '/');
    }

    private static function clean(string $text): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', str_replace("\u{00A0}", ' ', html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8'))));
    }
}
