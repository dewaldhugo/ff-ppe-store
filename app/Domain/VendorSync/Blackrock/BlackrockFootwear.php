<?php

declare(strict_types=1);

namespace App\Domain\VendorSync\Blackrock;

/**
 * What can be read from a Blackrock footwear page: the safety rating line (`EN20345:2022 S3L FO SR`, `EN20347 O3 WR FO HRO SRC`,
 * `S3 WR HRO SRC`) and the wording of the key points. Every reader is strict and returns nothing when the text does not state the
 * fact, so a guess never reaches the catalogue.
 */
final class BlackrockFootwear
{
    /** The classes of EN ISO 20345, 20346 and 20347, longest first so `S3S` is not read as `S3`. */
    private const string CLASS_PATTERN = '/(?<![A-Z0-9])(S1PL|S1PS|S3L|S3S|S7L|S7S|S1P|S1|S2|S3|S4|S5|S6|S7|SBP|SB|OB|O[1-6]|PB)(?![A-Z0-9])/';

    /** Feature codes the rating line states as whole words. `SR` is its own word: it does not match inside `SRC`. */
    private const array RATING_FEATURES = ['SRA', 'SRB', 'SRC', 'SR', 'ESD', 'CI', 'HI', 'HRO', 'WR', 'FO', 'SC', 'LG'];

    /** Slip resistance codes that say more than a bare `SR`. */
    private const array SLIP_CODES = ['SRA', 'SRB', 'SRC'];

    /** `S1 P`, `S1-P` and `SB-P` are one class written apart. */
    public static function rating(?string $rating): string
    {
        $text = mb_strtoupper((string) $rating);

        return (string) preg_replace('/(?<![A-Z0-9])(S[1-7]|SB|OB)[\s\-]+(PS|PL|P)(?![A-Z0-9])/', '$1$2', $text);
    }

    public static function safetyClass(?string $rating): ?string
    {
        return preg_match(self::CLASS_PATTERN, self::rating($rating), $match) === 1 ? $match[1] : null;
    }

    /**
     * @return list<string> The feature codes of the rating line, in the order it gives them.
     */
    public static function features(?string $rating): array
    {
        $text = self::rating($rating);
        $found = [];

        foreach (self::RATING_FEATURES as $code) {
            if (preg_match('/(?<![A-Z0-9\-])'.$code.'(?![A-Z0-9\-])/', $text, $match, PREG_OFFSET_CAPTURE) === 1) {
                $found[$code] = $match[0][1];
            }
        }

        asort($found);

        return array_map(strval(...), array_keys($found));
    }

    /**
     * Drops a bare `SR` when a more exact slip resistance code is there as well (the page lists `Slip Resistant` and the rating says `SRC`).
     *
     * @param  list<string>  $codes
     * @return list<string>
     */
    public static function withoutRedundantSlip(array $codes): array
    {
        return array_intersect(self::SLIP_CODES, $codes) === [] ? $codes : array_values(array_diff($codes, ['SR']));
    }

    /**
     * @return list<string> `EN ISO 20345:2022`, or `EN ISO 20347` when the page gives no year.
     */
    public static function standards(?string $rating): array
    {
        $standards = [];

        if (preg_match_all('/EN\s*(?:ISO\s*)?(2034[4-7])(?:\s*:\s*(20\d{2}))?/', mb_strtoupper((string) $rating), $matches, PREG_SET_ORDER) > 0) {
            foreach ($matches as $match) {
                $standards[] = 'EN ISO '.$match[1].(isset($match[2]) && $match[2] !== '' ? ':'.$match[2] : '');
            }
        }

        return array_values(array_unique($standards));
    }

    /**
     * The material of the toe cap, when the words say it: a composite or metal free cap, an aluminium one or a steel one.
     */
    public static function toecap(string $text): ?string
    {
        $text = mb_strtoupper($text);

        return match (true) {
            preg_match('/COMPOSITE|NON[\s\-]?METALLIC|METAL[\s\-]?FREE\s+TOE/', $text) === 1 => 'Composite',
            preg_match('/ALUMINIUM|ALUMINUM/', $text) === 1 => 'Aluminium',
            preg_match('/STEEL\s+TOE/', $text) === 1 => 'Steel',
            default => null,
        };
    }
}
