<?php

declare(strict_types=1);

namespace App\Domain\VendorSync\Beeswift;

use Illuminate\Support\Str;

/**
 * Reading the text fields of the Beeswift data file: product names, and the sales text that comes as bullet points.
 */
final class BeeswiftText
{
    /** The contract allows 3 to 10 key points. */
    public const int MAX_KEY_POINTS = 10;

    /** A name with this share of lowercase letters or less is written in capitals (`... 10 x 18 - MEDIUM` is). */
    private const float SHOUTING_LOWERCASE_SHARE = 0.15;

    /**
     * A product name. Whitespace is collapsed, and a name that arrives in capitals is made title case, keeping the listed
     * acronyms (`EN`, `PVC`, ...) in capitals and a word the vendor wrote in lower case (the `x` of `10 x 18`) as it is.
     *
     * @param  list<string>  $acronyms
     */
    public static function name(?string $value, array $acronyms = []): string
    {
        $name = trim((string) preg_replace('/\s+/u', ' ', (string) $value));
        $letters = preg_match_all('/\p{L}/u', $name);

        if ($letters === 0 || preg_match_all('/\p{Ll}/u', $name) / $letters > self::SHOUTING_LOWERCASE_SHARE) {
            return $name;
        }

        $keep = array_flip(array_map('strtoupper', $acronyms));

        return trim((string) preg_replace_callback('/[\p{L}\p{N}\']+/u', function (array $match) use ($keep): string {
            $word = $match[0];

            if (preg_match('/\p{Lu}/u', $word) !== 1 && preg_match('/\p{Ll}/u', $word) === 1) {
                return $word;
            }

            if (isset($keep[strtoupper($word)]) || preg_match('/\d/', $word) === 1) {
                return strtoupper($word);
            }

            return Str::title(Str::lower($word));
        }, $name));
    }

    /**
     * The name without the brand it starts with. The product's slug is the brand and the name, so `Click Medical Large First Aid
     * Kit` under the brand `Click Medical` would be `click-medical-click-medical-large-first-aid-kit`. A name that is only the
     * brand is left as it is.
     */
    public static function withoutBrand(string $name, ?string $brand): string
    {
        if ($brand === null || $brand === '') {
            return $name;
        }

        // Accents are ignored: the brand `Bollé` starts the name `Bolle Seamless Eyewear`.
        $length = mb_strlen($brand);

        if (strcasecmp(Str::ascii(mb_substr($name, 0, $length)), Str::ascii($brand)) !== 0) {
            return $name;
        }

        $rest = mb_substr($name, $length);

        if (preg_match('/^[\s\-:]+/u', $rest) !== 1) {
            return $name;
        }

        $rest = trim((string) preg_replace('/^[\s\-:]+/u', '', $rest));

        return $rest === '' ? $name : $rest;
    }

    /**
     * A colour: title case, with the vendor's separators kept (`Black/Grey`, `Saturn Yellow / Navy`).
     */
    public static function colour(?string $value): ?string
    {
        $colour = trim((string) preg_replace('/\s+/u', ' ', (string) $value));

        return $colour === '' ? null : Str::title(Str::lower($colour));
    }

    /**
     * The prose and the bullet points of the sales text. The vendor writes bullets as `* point` in the plain text and as a
     * bare `&#149` (no semicolon) in the HTML text. The HTML text is preferred for the prose and either may give the
     * bullets. Bullets beyond the tenth are returned in `$more`, to be folded into the description.
     *
     * @return array{prose: ?string, bullets: list<string>, more: list<string>}
     */
    public static function sales(?string $html, ?string $plain): array
    {
        $fromHtml = self::split((string) $html);
        $fromPlain = self::split((string) $plain);

        $prose = $fromHtml['prose'] ?? $fromPlain['prose'];
        $bullets = $fromHtml['bullets'] !== [] ? $fromHtml['bullets'] : $fromPlain['bullets'];

        return [
            'prose' => $prose,
            'bullets' => array_slice($bullets, 0, self::MAX_KEY_POINTS),
            'more' => array_slice($bullets, self::MAX_KEY_POINTS),
        ];
    }

    /**
     * @return array{prose: ?string, bullets: list<string>}
     */
    private static function split(string $text): array
    {
        if (trim($text) === '') {
            return ['prose' => null, 'bullets' => []];
        }

        $text = (string) preg_replace('/<br\s*\/?>|<\/p>|<\/li>/i', "\n", $text);
        $text = (string) preg_replace('/&#149;?|&bull;|\x{2022}/u', '*', $text);
        $text = html_entity_decode(strip_tags($text), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $parts = preg_split('/\*/', $text) ?: [];

        $clean = fn (string $part): string => trim((string) preg_replace('/\s+/u', ' ', $part));
        $prose = $clean((string) array_shift($parts));
        $bullets = array_values(array_filter(array_map($clean, $parts), fn (string $part): bool => $part !== ''));

        return ['prose' => $prose === '' ? null : $prose, 'bullets' => $bullets];
    }
}
