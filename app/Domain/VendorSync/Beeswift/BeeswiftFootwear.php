<?php

declare(strict_types=1);

namespace App\Domain\VendorSync\Beeswift;

use App\Domain\VendorSync\Normalisers\Sizes;

/**
 * What can be read from a Beeswift footwear row's own wording. The data file has no columns for the safety class, the
 * features, the standard, the toecap or the EU size: they are in the descriptions (`JCB SPARK 2 COMPOSITE MID CUT S3S BLACK
 * 09(43)`, `... EN ISO 20345 S2 SRC`). Every reader is strict and returns nothing when the text does not state the fact, so a
 * guess never reaches the catalogue.
 */
final class BeeswiftFootwear
{
    /** An EU size outside this range is not a shoe size. */
    private const float EU_MIN = 33.0;

    private const float EU_MAX = 55.0;

    /** The classes of EN ISO 20345, 20346 and 20347, longest first so `S3S` is not read as `S3`. */
    private const string CLASS_PATTERN = '/(?<![A-Z0-9])(S1PS|S3S|S7S|S1P|S1|S2|S3|S4|S5|S6|S7|SBP|SB|OB|O[1-6]|PB)(?![A-Z0-9])/';

    /** Feature codes that are unambiguous as a whole word. */
    private const array FEATURE_WORDS = ['SRA', 'SRB', 'SRC', 'ESD', 'CI', 'HI', 'HRO', 'WR', 'FO'];

    /**
     * The words of a row that describe the product, as one upper case string.
     *
     * @param  array<string, mixed>  $row
     */
    public static function text(array $row): string
    {
        $html = html_entity_decode(strip_tags((string) ($row[BeeswiftColumns::HTML_SALES_TEXT] ?? '')), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = implode(' ', [
            (string) ($row[BeeswiftColumns::DESCRIPTION] ?? ''),
            (string) ($row[BeeswiftColumns::WEB_DESCRIPTION] ?? ''),
            (string) ($row[BeeswiftColumns::SALES_TEXT] ?? ''),
            $html,
        ]);

        // `S1 P` and `S1 PS` are one class written with a space.
        $text = mb_strtoupper($text);

        return (string) preg_replace('/(?<![A-Z0-9])(S[1-7]|SB|OB)\s+(PS|P)(?![A-Z0-9])/', '$1$2', $text);
    }

    public static function safetyClass(string $text): ?string
    {
        return preg_match(self::CLASS_PATTERN, $text, $match) === 1 ? $match[1] : null;
    }

    /**
     * @return list<string> Contract feature codes found as whole words, in the order the file lists them.
     */
    public static function features(string $text): array
    {
        $found = [];

        foreach (self::FEATURE_WORDS as $word) {
            if (preg_match('/(?<![A-Z0-9\-])'.$word.'(?![A-Z0-9\-])/', $text) === 1) {
                $found[$word] = strpos($text, $word);
            }
        }

        if (preg_match('/NON[\s\-]?METALLIC|METAL[\s\-]?FREE/', $text) === 1) {
            $found['METAL_FREE'] = (int) strpos($text, 'METAL');
        }

        if (preg_match('/WATERPROOF|WATER[\s\-]?RESISTANT UPPER/', $text) === 1) {
            $found['WR'] ??= (int) strpos($text, 'WATER');
        }

        asort($found);

        return array_map(strval(...), array_keys($found));
    }

    /**
     * @return list<string>
     */
    public static function standards(string $text): array
    {
        $standards = [];

        if (preg_match_all('/EN\s*ISO\s*(2034[4-7])(?:\s*:\s*(20\d{2}))?/', $text, $matches, PREG_SET_ORDER) > 0) {
            foreach ($matches as $match) {
                $standards[] = 'EN ISO '.$match[1].(isset($match[2]) && $match[2] !== '' ? ':'.$match[2] : '');
            }
        }

        return array_values(array_unique($standards));
    }

    public static function toecap(string $text): ?string
    {
        return match (true) {
            preg_match('/COMPOSITE|NON[\s\-]?METALLIC TOE/', $text) === 1 => 'Composite',
            preg_match('/ALUMINIUM|ALUMINUM|AIRTOE/', $text) === 1 => 'Aluminium',
            preg_match('/STEEL\s+TOE|STEEL\s+CAP|STEEL\s+SAFETY\s+TOE/', $text) === 1 => 'Steel',
            default => null,
        };
    }

    public static function cut(string $text): ?string
    {
        return match (true) {
            preg_match('/MID[\s\-]?CUT/', $text) === 1 => 'Mid',
            preg_match('/LOW[\s\-]?CUT/', $text) === 1 => 'Low',
            preg_match('/HIGH[\s\-]?(CUT|LEG)/', $text) === 1 => 'High',
            default => null,
        };
    }

    /**
     * The UK size, and the EU size when the size cell carries both (`41/07`). Null UK when the cell is not a shoe size.
     *
     * @return array{0: ?string, 1: ?string}
     */
    public static function ukSize(string $size): array
    {
        $size = trim($size);
        $uk = Sizes::uk($size);

        if ($uk !== null) {
            return [$uk, null];
        }

        if (preg_match('#^(\d{1,2}(?:\.5)?)\s*/\s*(\d{1,2}(?:\.5)?)$#', $size, $match) === 1) {
            [$low, $high] = (float) $match[1] <= (float) $match[2] ? [$match[1], $match[2]] : [$match[2], $match[1]];

            if ((float) $high >= self::EU_MIN && (float) $low < self::EU_MIN) {
                return [Sizes::uk($low), self::eu($high)];
            }
        }

        return [null, null];
    }

    /**
     * The EU size in a description that gives one next to the UK size: `06(39)`, `06.5 (40)`, `SIZE 10 EU46`, `45/10.5`,
     * `SIZE 06/39`. A number counts only when it is a plausible EU size, and in the `a/b` form only when the other number is
     * this row's UK size.
     */
    public static function euSize(string $description, string $uk): ?string
    {
        $text = mb_strtoupper($description);

        if (preg_match_all('/\(\s*(\d{2}(?:\.5)?)\s*\)/', $text, $matches) > 0) {
            $eu = self::eu((string) end($matches[1]));

            if ($eu !== null) {
                return $eu;
            }
        }

        if (preg_match('/EU\s*(\d{2}(?:\.5)?)(?![\d.])/', $text, $match) === 1) {
            $eu = self::eu($match[1]);

            if ($eu !== null) {
                return $eu;
            }
        }

        if (preg_match_all('#(?<![\d./])(\d{1,2}(?:\.5)?)\s*/\s*(\d{1,2}(?:\.5)?)(?![\d/])#', $text, $pairs, PREG_SET_ORDER) > 0) {
            foreach (array_reverse($pairs) as $pair) {
                foreach ([[$pair[1], $pair[2]], [$pair[2], $pair[1]]] as [$euCandidate, $ukCandidate]) {
                    if (Sizes::uk($ukCandidate) === $uk && self::eu($euCandidate) !== null) {
                        return self::eu($euCandidate);
                    }
                }
            }
        }

        return null;
    }

    private static function eu(string $value): ?string
    {
        if (! is_numeric($value) || (float) $value < self::EU_MIN || (float) $value > self::EU_MAX) {
            return null;
        }

        return rtrim(rtrim(number_format((float) $value, 1, '.', ''), '0'), '.');
    }
}
