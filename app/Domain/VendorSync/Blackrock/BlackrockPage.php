<?php

declare(strict_types=1);

namespace App\Domain\VendorSync\Blackrock;

use DOMDocument;
use DOMElement;
use DOMNode;
use DOMXPath;

/**
 * Reads one product page of blackrockworkwear.com into the snapshot record that `vendorsync:blackrock-pages` saves. Pure: it gets
 * the HTML and returns an array, so a saved page is the whole test fixture.
 *
 * The record (every value a string, or a list of strings, as the page gives it; nothing is interpreted here):
 *
 *     ['url', 'slug', 'category' (the small heading above the title: Footwear, Hi-Vis), 'title', 'code' (the style code, a prefix of
 *      its SKUs, or empty), 'size_range', 'rating' (`EN20345 S3 SRC`), 'description', 'bullets' => [...], 'features' => [['label', 'icon']],
 *      'images' => [['url', 'name' (the picture's alt text: its file name, or the colour for the main picture), 'fallback' (the 1320 px copy)]], 'spec_url' (the Download Specification PDF), 'video' (the product video's MP4, or null)]
 *
 * The declaration of conformity and the user information sheet are not read: they are not wanted (docs/data-contract.md).
 */
final class BlackrockPage
{
    /**
     * @return ?array<string, mixed> Null when the HTML is not a product page (no title).
     */
    public static function parse(string $html, string $url): ?array
    {
        $dom = new DOMDocument;
        $previous = libxml_use_internal_errors(true);
        $dom->loadHTML('<?xml encoding="UTF-8">'.$html);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        $xpath = new DOMXPath($dom);
        $detail = '//*[@id="product-description"]';

        $title = self::text($xpath->query("{$detail}//h1")->item(0));

        if ($title === null) {
            return null;
        }

        $facts = self::facts($xpath, $detail);

        return [
            'url' => $url,
            'slug' => self::slug($url),
            'category' => self::text($xpath->query("{$detail}//h4[following-sibling::h1]")->item(0)),
            'title' => $title,
            'code' => $facts['product code'] ?? null,
            'size_range' => $facts['size range'] ?? null,
            'rating' => $facts['safety rating(s)'] ?? null,
            'description' => self::description($xpath, $detail),
            'bullets' => self::bullets($xpath, $detail),
            'features' => self::features($xpath),
            'images' => self::images($xpath),
            'spec_url' => self::specificationUrl($xpath),
            'video' => self::video($xpath),
        ];
    }

    /** The page's slug: the last part of `/product/{slug}`. */
    public static function slug(string $url): string
    {
        return trim((string) basename((string) parse_url($url, PHP_URL_PATH)));
    }

    /**
     * The `Product Code`, `Size Range` and `Safety Rating(s)` lines of the specification block: a bold label, then its value up to
     * the next line break.
     *
     * @return array<string, string>
     */
    private static function facts(DOMXPath $xpath, string $detail): array
    {
        $facts = [];

        foreach ($xpath->query("{$detail}//*[contains(@class, 'spec-div')]//b") ?: [] as $label) {
            $name = mb_strtolower(rtrim(trim($label->textContent), ':'));
            $value = '';

            for ($node = $label->nextSibling; $node !== null && $node->nodeName !== 'br'; $node = $node->nextSibling) {
                $value .= $node->textContent;
            }

            $value = self::clean($value) ?? '';

            if ($name !== '' && $value !== '') {
                $facts[$name] = $value;
            }
        }

        return $facts;
    }

    /**
     * The text of the specification block that comes before its `Product Code` line, without the "Read More" link. Most pages put it
     * in a paragraph; some leave it as bare text in the block.
     */
    private static function description(DOMXPath $xpath, string $detail): ?string
    {
        $block = $xpath->query("{$detail}//*[contains(@class, 'spec-div')]")->item(0);

        if ($block === null) {
            return null;
        }

        $paragraph = $xpath->query('.//p', $block)->item(0);

        if ($paragraph !== null && self::text($paragraph) !== null) {
            $copy = $paragraph->cloneNode(true);

            foreach (iterator_to_array((new DOMXPath($paragraph->ownerDocument))->query('.//a', $copy) ?: []) as $link) {
                $link->parentNode?->removeChild($link);
            }

            return self::text($copy);
        }

        $text = '';

        foreach ($block->childNodes as $node) {
            if ($node->nodeName === 'b') {
                break;
            }

            if ($node->nodeName === '#text' || $node->nodeName === 'span') {
                $text .= $node->textContent;
            }
        }

        return self::clean($text);
    }

    /**
     * The key points under the title. The list of related articles that follows them is not a key point.
     *
     * @return list<string>
     */
    private static function bullets(DOMXPath $xpath, string $detail): array
    {
        $bullets = [];

        foreach ($xpath->query("{$detail}/ul[not(preceding-sibling::h4[contains(., 'Related')])]/li | {$detail}/p/ul[not(preceding::h4[contains(., 'Related')])]/li") ?: [] as $item) {
            $text = self::text($item);

            if ($text !== null) {
                $bullets[] = $text;
            }
        }

        return array_values(array_unique($bullets));
    }

    /**
     * @return list<array{label: string, icon: ?string}>
     */
    private static function features(DOMXPath $xpath): array
    {
        $features = [];

        foreach ($xpath->query("//*[contains(@class, 'product-feature-item')]") ?: [] as $item) {
            $label = self::text($xpath->query(".//*[contains(@class, 'product-feature-title')]", $item)->item(0));

            if ($label !== null) {
                $icon = $xpath->query('.//img', $item)->item(0);
                $features[] = ['label' => $label, 'icon' => $icon instanceof DOMElement ? self::https($icon->getAttribute('src')) : null];
            }
        }

        return $features;
    }

    /**
     * The picture slider's images at full size (the `source` of each `picture` is the uploaded original; the `img` is a resized copy).
     *
     * @return list<array{url: string, name: ?string, fallback: ?string}>
     */
    private static function images(DOMXPath $xpath): array
    {
        $images = [];

        foreach ($xpath->query("//a[contains(@class, 'imageslider')]") ?: [] as $slide) {
            $source = $xpath->query('.//source', $slide)->item(0);
            $img = $xpath->query('.//img', $slide)->item(0);
            $url = self::https($source instanceof DOMElement ? $source->getAttribute('srcset') : '')
                ?? self::https($img instanceof DOMElement ? $img->getAttribute('src') : '');

            if ($url !== null) {
                $resized = self::https($img instanceof DOMElement ? $img->getAttribute('src') : '');
                $images[$url] = [
                    'url' => $url,
                    'name' => $img instanceof DOMElement && $img->getAttribute('alt') !== '' ? $img->getAttribute('alt') : null,
                    'fallback' => $resized !== $url ? $resized : null,
                ];
            }
        }

        return array_values($images);
    }

    private static function specificationUrl(DOMXPath $xpath): ?string
    {
        foreach ($xpath->query("//a[contains(@class, 'downloadpdf-btn')]") ?: [] as $link) {
            if ($link instanceof DOMElement && stripos($link->textContent, 'specification') !== false) {
                $url = self::https($link->getAttribute('href'));

                if ($url !== null && preg_match('/\.pdf$/i', (string) parse_url($url, PHP_URL_PATH)) === 1) {
                    return $url;
                }
            }
        }

        return null;
    }

    private static function video(DOMXPath $xpath): ?string
    {
        $source = $xpath->query('//video[@id="product-video"]//source')->item(0);

        return $source instanceof DOMElement ? self::https($source->getAttribute('src')) : null;
    }

    /** An absolute https address, or null. A `srcset` holds the address and then a width, so the first word is taken. */
    private static function https(string $value): ?string
    {
        $url = trim((string) preg_split('/\s+/', trim($value))[0]);

        return preg_match('#^https://[^\s]+$#i', $url) === 1 ? $url : null;
    }

    private static function text(?DOMNode $node): ?string
    {
        return $node === null ? null : self::clean($node->textContent);
    }

    private static function clean(string $value): ?string
    {
        $value = trim((string) preg_replace('/[\s\x{00A0}]+/u', ' ', $value));

        return $value === '' ? null : $value;
    }
}
