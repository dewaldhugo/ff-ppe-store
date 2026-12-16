<?php

declare(strict_types=1);

namespace App\Domain\VendorSync\Portwest;

/**
 * One product page of portwest.com (`/products/view/{style}/{colour code}`), parsed into the small record the Portwest mapper
 * reads. The page is server rendered, so no script is run. Pure: it gets the page's HTML and returns an array, or null when the
 * page has no product heading (a missing style, an error page).
 *
 * What the page gives: the style code and name, the colour (one page is one colour; the swatch list names the others), the size
 * range as one text (`XS - 6XL`, `36 - 49`), a description, the feature bullets, the standards, the materials and the gallery
 * images. It lists no per-size rows, no barcodes and no price.
 */
final class PortwestPage
{
    /**
     * @return array{
     *     code: string,
     *     colour_code: string,
     *     colour: string,
     *     fit: ?string,
     *     fits: array<string, string>,
     *     name: string,
     *     description: ?string,
     *     features: list<string>,
     *     standards: list<string>,
     *     size_range: ?string,
     *     upper: ?string,
     *     sole: ?string,
     *     swatches: list<string>,
     *     images: list<string>,
     *     datasheet_url: ?string,
     *     source_url: string
     * }|null
     */
    public static function parse(string $html, string $url): ?array
    {
        $heading = preg_match('#<h2>\s*([A-Z0-9]+)\s*-\s*([^<]+?)\s*</h2>\s*<div class="ratings-container">\s*<h2>\s*([^<]*?)\s*</h2>#s', $html, $match);

        if ($heading !== 1) {
            return null;
        }

        [$code, $name, $colour] = [$match[1], self::text($match[2]), self::text($match[3])];

        $path = (string) parse_url($url, PHP_URL_PATH);
        $colourCode = basename($path);

        // A style made in more than one fit (Regular, Short) has a button for each, and the colour heading carries the fit
        // (`Orange Short`): the colour is what is left, and the fit is kept apart.
        $fits = self::fits($html, $code);
        $fit = $fits[$colourCode] ?? null;

        if ($fit !== null && strcasecmp(substr($colour, -strlen($fit)), $fit) === 0) {
            $colour = trim(substr($colour, 0, -strlen($fit)));
        }

        $description = self::first('#<p class="text-justify">(.*?)</p>#s', $html);
        $content = self::between($html, '<section id="content3"', '</section>');
        $technical = self::between($html, '<section id="content4"', '</section>');

        return [
            'code' => $code,
            'colour_code' => $colourCode,
            'colour' => $colour,
            'fit' => $fit,
            'fits' => $fits,
            'name' => $name,
            'description' => $description === null ? null : self::nullIfBlank(self::text($description)),
            'features' => self::listAfter($content, 'Features'),
            'standards' => self::listAfter($technical, 'Standards'),
            'size_range' => self::sizeRange($html),
            'upper' => self::labelled($content, 'Upper'),
            'sole' => self::labelled($content, 'Sole'),
            'swatches' => self::swatches($html, $code),
            'images' => self::images($html),
            'datasheet_url' => self::datasheet($html),
            'source_url' => $url,
        ];
    }

    /**
     * The file name a page is saved under: `ES440-ORR`.
     */
    public static function fileName(string $code, string $colourCode): string
    {
        return strtoupper($code).'-'.strtoupper($colourCode);
    }

    private static function sizeRange(string $html): ?string
    {
        $range = self::first('#<label>\s*Size Range\s*:\s*</label>\s*<div class="std_titles">\s*([^<]*?)\s*</div>#s', $html);

        return $range === null ? null : self::nullIfBlank(self::text($range));
    }

    /**
     * The bullets under an `<h3>` heading, up to the next line break or the next heading (a page with no wash care block has
     * its documentation links straight after the standards).
     *
     * @return list<string>
     */
    private static function listAfter(string $section, string $heading): array
    {
        $start = strpos($section, '>'.$heading.'</h3>');

        if ($start === false) {
            return [];
        }

        $block = substr($section, $start + strlen('>'.$heading.'</h3>'));

        if (preg_match('#<br\s*/?>|<h3#i', $block, $stop, PREG_OFFSET_CAPTURE) === 1) {
            $block = substr($block, 0, (int) $stop[0][1]);
        }

        preg_match_all('#<li>(.*?)</li>#s', $block, $items);

        $list = [];

        foreach ($items[1] as $item) {
            $text = self::text($item);

            if ($text !== '') {
                $list[] = $text;
            }
        }

        return $list;
    }

    /**
     * `<strong>Upper:</strong> Crazy Horse Leather<br>`: the text after a bold label, up to the next tag.
     */
    private static function labelled(string $section, string $label): ?string
    {
        $value = self::first('#<strong>\s*'.preg_quote($label, '#').'\s*:\s*</strong>\s*([^<]*)#s', $section);

        return $value === null ? null : self::nullIfBlank(self::text($value));
    }

    /**
     * The colour codes of the swatch list that belong to this style, in page order, without repeats.
     *
     * @return list<string>
     */
    private static function swatches(string $html, string $code): array
    {
        // A colour swatch is a link around its picture; the fit buttons sit in the same kind of list but are text.
        preg_match_all('#href="/products/view/'.preg_quote($code, '#').'/([A-Z0-9]+)"[^>]*>\s*<img#', $html, $matches);

        return array_values(array_unique($matches[1]));
    }

    /**
     * The fit buttons of a style made in more than one fit: colour code => the fit's name (`ORR` => `Regular`, `ORS` => `Short`).
     * Empty for a style with a single fit, which has no buttons.
     *
     * @return array<string, string>
     */
    private static function fits(string $html, string $code): array
    {
        preg_match_all('#<a\s+class="btn[^"]*"\s+href="/products/view/'.preg_quote($code, '#').'/([A-Z0-9]+)"\s+role="button">\s*([^<]*?)\s*</a>#', $html, $matches, PREG_SET_ORDER);

        $fits = [];

        foreach ($matches as $match) {
            $label = self::text($match[2]);

            if ($label !== '') {
                $fits[$match[1]] ??= $label;
            }
        }

        return $fits;
    }

    /**
     * The datasheet PDF of this colour (`documents.portwest.com/datasheet.php?style=FW57&lang=GB&itemcol=FW57BKR`), from the
     * Documentation list. The page also carries a commented out link with the style left blank; that one is not a link.
     */
    private static function datasheet(string $html): ?string
    {
        $content = self::between($html, '<section id="content4"', '</section>');

        if (preg_match('#href="(https://documents\.portwest\.com/datasheet\.php\?style=[A-Z0-9]+&(?:amp;)?lang=[A-Z]+&(?:amp;)?itemcol=[A-Z0-9]+)"#', $content, $match) !== 1) {
            return null;
        }

        return html_entity_decode($match[1], ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }

    /**
     * The full size gallery pictures, in page order: the front first, then the back (`..._R.jpg`).
     *
     * @return list<string>
     */
    private static function images(string $html): array
    {
        $gallery = self::between($html, 'product-single-carousel', 'prod-thumbnail');

        preg_match_all('#data-zoom-image="(https://[^"]+)"#', $gallery, $matches);

        return array_values(array_unique($matches[1]));
    }

    private static function between(string $html, string $from, string $to): string
    {
        $start = strpos($html, $from);

        if ($start === false) {
            return '';
        }

        $end = strpos($html, $to, $start);

        return $end === false ? substr($html, $start) : substr($html, $start, $end - $start);
    }

    private static function first(string $pattern, string $subject): ?string
    {
        return preg_match($pattern, $subject, $match) === 1 ? $match[1] : null;
    }

    private static function text(string $html): string
    {
        $text = html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return trim((string) preg_replace('/\s+/u', ' ', $text));
    }

    private static function nullIfBlank(string $value): ?string
    {
        return $value === '' ? null : $value;
    }
}
