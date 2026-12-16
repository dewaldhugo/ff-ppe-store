<?php

declare(strict_types=1);

namespace App\Domain\VendorSync\Portwest;

/**
 * Turns the size range of a Portwest page (`XS - 6XL`, `S - XXXL`, `28 - 50`, `36 - 49`) into the list of sizes it stands for.
 * The page lists no sizes one by one, only the two ends, so the sizes between them come from the scale the ends are on:
 *
 * - letters: the alphabetic garment scale (XS, S, M, L, XL, XXL, 3XL...), with `2XL`, `XXXL` and the like read as the same size;
 * - numbers: a step of one for a footwear EU size, and a step of two for a waist in inches (28, 30, 32...), the way trousers
 *   are made. The step is an assumption the page does not state.
 *
 * A range that is one size (`One Size`, `M`), or one this class cannot read, comes back as it is or empty: it never guesses.
 */
final class PortwestSizes
{
    /** The garment scale, in order. Each size once, in the contract's short form (data-contract.md, Product options). */
    private const array SCALE = ['XXS', 'XS', 'S', 'M', 'L', 'XL', 'XXL', '3XL', '4XL', '5XL', '6XL'];

    /** Other spellings, upper case, to the short form. */
    private const array ALIASES = [
        '2XL' => 'XXL', 'XXXL' => '3XL', 'XXXXL' => '4XL', 'XXXXXL' => '5XL', 'XXXXXXL' => '6XL',
        'SMALL' => 'S', 'MEDIUM' => 'M', 'LARGE' => 'L',
    ];

    /**
     * @return list<string> Empty when the range cannot be read.
     */
    public static function expand(?string $range, bool $footwear): array
    {
        $range = trim((string) $range);

        if ($range === '') {
            return [];
        }

        $ends = preg_split('/\s*[-\x{2013}\x{2014}]\s*/u', $range) ?: [];

        if (count($ends) === 1) {
            return [self::letter($ends[0]) ?? $ends[0]];
        }

        if (count($ends) !== 2) {
            return [];
        }

        [$from, $to] = $ends;

        if (ctype_digit($from) && ctype_digit($to)) {
            return self::numbers((int) $from, (int) $to, $footwear ? 1 : 2);
        }

        $first = array_search(self::letter($from), self::SCALE, true);
        $last = array_search(self::letter($to), self::SCALE, true);

        if ($first === false || $last === false || $first > $last) {
            return [];
        }

        return array_slice(self::SCALE, $first, $last - $first + 1);
    }

    /**
     * The short form of a letter size, or null when it is not on the scale.
     */
    public static function letter(string $size): ?string
    {
        $size = strtoupper(trim($size));
        $size = self::ALIASES[$size] ?? $size;

        return in_array($size, self::SCALE, true) ? $size : null;
    }

    /**
     * @return list<string>
     */
    private static function numbers(int $from, int $to, int $step): array
    {
        if ($from > $to) {
            return [];
        }

        $sizes = [];

        for ($size = $from; $size <= $to; $size += $step) {
            $sizes[] = (string) $size;
        }

        return $sizes;
    }
}
