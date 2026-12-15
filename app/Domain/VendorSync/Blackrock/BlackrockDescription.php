<?php

declare(strict_types=1);

namespace App\Domain\VendorSync\Blackrock;

/**
 * A price list description taken apart. The price list has no colour, size or product columns: everything is in one line of
 * text, joined by ` - `:
 *
 *     Carson Composite Trainer - Size 08 (Euro 42)           name, size
 *     Pendle Composite Dealer Boot - black - Size 03 (Euro 36)  name, colour, size
 *     Hi-Vis Waistcoat - Yellow - Size 2XL
 *     Workman Trouser - Navy, regular leg - Size 30            colour and leg length
 *     Hi-Vis Polycotton Trousers - Yellow - 30"R               colour, waist and leg length
 *     Breeze Trainer - Size 03 (Euro 36) - boxed               packaging after the size
 *     Latex Gripper Glove - box 30 pairs - Size 08             packaging before the size
 *
 * Only strict patterns are recognised. A part that is none of a size, a colour, a leg length or a packaging is returned in
 * `$unparsed` and left for a person to look at, never guessed at: the grouping treats it as part of the product's name, so two
 * different things are never merged into one product by accident.
 */
final readonly class BlackrockDescription
{
    /** Colour words, lower case. A colour part is one or more of these joined by `/`, `,` or a space (`Yellow/Blue`, `Dark Grey`). */
    private const array COLOURS = [
        'black', 'grey', 'gray', 'navy', 'yellow', 'orange', 'red', 'green', 'blue', 'brown', 'stone', 'white', 'tan', 'sand',
        'royal', 'olive', 'khaki', 'camo', 'pink', 'silver', 'charcoal', 'dark', 'light', 'bottle', 'lime', 'sage', 'purple',
        'burgundy', 'honey', 'natural', 'clear', 'amber', 'hi-vis', 'multi', 'neon',
    ];

    private const array LEGS = ['r' => 'Regular', 'l' => 'Long', 's' => 'Short', 'regular' => 'Regular', 'long' => 'Long', 'short' => 'Short'];

    /**
     * @param  list<string>  $unparsed
     */
    private function __construct(
        // The product name: the text before the first ` - `.
        public string $stem,
        // As written (`black`, `Yellow/Blue`); the mapper turns it into a colour name.
        public ?string $colour,
        // `Regular`, `Long` or `Short`, from `regular leg` or the `R`, `L`, `S` of `30"R`.
        public ?string $leg,
        // `carded`, `boxed`, `box 30 pairs`, `20pk`: how the same product is packed. A different packing is a different SKU
        // with its own code, so it is part of what makes a product.
        public ?string $packaging,
        // The text after `Size` (`08 (Euro 42)`, `2XL`, `07`), or the waist of `30"R`, or `4-6 years`. Null when the line names
        // no size (a one size product).
        public ?string $size,
        // `03` and `36` from `03 (Euro 36)`. Null when the size has no such brackets.
        public ?string $uk,
        public ?string $eu,
        public array $unparsed,
    ) {}

    public static function parse(string $description): self
    {
        $parts = preg_split('/\s+-\s+/', trim((string) preg_replace('/\s+/', ' ', $description))) ?: [''];
        $stem = (string) array_shift($parts);

        $colour = null;
        $leg = null;
        $packaging = null;
        $size = null;
        $unparsed = [];

        foreach ($parts as $part) {
            if (preg_match('/^size\s*(\S.*)$/i', $part, $match) === 1) {
                $size = $match[1];

                continue;
            }

            // `Size` with nothing after it: the price list names no size for that SKU.
            if (strcasecmp($part, 'size') === 0) {
                continue;
            }

            if (preg_match('/^(\d{2,3})\s*"\s*([RLS])$/i', $part, $match) === 1) {
                $size = $match[1];
                $leg = self::LEGS[strtolower($match[2])];

                continue;
            }

            if (preg_match('/^\d+(?:\s*-\s*\d+)?\s*(?:years?|yrs?)$/i', $part) === 1) {
                $size = $part;

                continue;
            }

            if (self::isPackaging($part)) {
                $packaging = strtolower($part);

                continue;
            }

            $found = self::colourAndLeg($part);

            if ($found !== null) {
                $colour ??= $found[0];
                $leg ??= $found[1];

                continue;
            }

            $unparsed[] = $part;
        }

        [$uk, $eu] = self::shoeSize($size);

        return new self($stem, $colour, $leg, $packaging, $size, $uk, $eu, $unparsed);
    }

    /**
     * What makes one product: the name and the packaging, with every part that was not understood kept in, so an unknown part
     * separates products rather than joining them.
     */
    public function productKey(): string
    {
        return mb_strtolower(implode(' | ', array_filter([$this->stem, $this->packaging, ...$this->unparsed], fn (?string $part): bool => $part !== null && $part !== '')));
    }

    /** The product's display name: the stem, then any part that was not understood, so two products never share a name by accident. */
    public function productName(): string
    {
        return implode(' - ', [$this->stem, ...$this->unparsed]);
    }

    private static function isPackaging(string $part): bool
    {
        return preg_match('/^(?:carded|boxed|single|polybag|plain polybag|drawstring bag|bagged|bag(?: \d+)?(?: \(carded\))?|box(?: of)?(?: \d+)?(?: pairs?)?|\d+ pairs?(?: pack)?|\d+\s*pk|pack of \d+|\d+ pack)$/i', $part) === 1;
    }

    /**
     * `black`, `Yellow/Blue`, `Navy, regular leg`, `regular leg` as a colour and a leg length. Null when any word is neither.
     *
     * @return array{0: ?string, 1: ?string}|null
     */
    private static function colourAndLeg(string $part): ?array
    {
        $colour = null;
        $leg = null;

        foreach (explode(',', $part) as $piece) {
            $piece = trim($piece);

            if ($piece === '') {
                return null;
            }

            if (preg_match('/^(regular|long|short) leg$/i', $piece, $match) === 1) {
                $leg = self::LEGS[strtolower($match[1])];

                continue;
            }

            foreach (preg_split('/[\/\s]+/', strtolower($piece)) ?: [] as $word) {
                if (! in_array($word, self::COLOURS, true)) {
                    return null;
                }
            }

            $colour = $piece;
        }

        return $colour === null && $leg === null ? null : [$colour, $leg];
    }

    /**
     * `08 (Euro 42)` as `08` and `42`.
     *
     * @return array{0: ?string, 1: ?string}
     */
    private static function shoeSize(?string $size): array
    {
        if ($size !== null && preg_match('/^(\d{1,2}(?:\.\d)?)\s*\(\s*(?:euro|eu)\s*(\d{2}(?:\.\d)?)\s*\)$/i', $size, $match) === 1) {
            return [$match[1], $match[2]];
        }

        return [null, null];
    }
}
