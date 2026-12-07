<?php

declare(strict_types=1);

namespace App\Domain\VendorSync\Support;

use App\Domain\VendorSync\Exceptions\SourceAborted;
use Generator;
use XMLReader;
use ZipArchive;

/**
 * Reads the first worksheet of an Excel (.xlsx) file one row at a time, with PHP's own zip and XML extensions and no package.
 *
 * Cells come out as strings: text as written, a number with its binary noise removed (`18.100000000000001` is `18.1`), a whole
 * number as it is, a date as its serial number (the reader does not know which cells are dates). Formulas give their cached
 * value. Empty cells are left out, so a row is a map from a 1-based column number to the text of the cell, and a row with no
 * cell at all is not returned.
 *
 * Reads the first worksheet by default; pass `$sheetName` to read a named worksheet of a workbook with several instead
 * (Stanley's `PriceList` and `BarCodes`, in a workbook that also has `DX Import`, `OrderFormFootwear` and `OrderFormClothing`).
 */
final class XlsxReader
{
    public function __construct(
        private readonly string $path,
        private readonly ?string $sheetName = null,
    ) {}

    /**
     * @return Generator<int, array<int, string>> The row number, and the cells of the row by column.
     *
     * @throws SourceAborted when the file is not a readable workbook.
     */
    public function rows(): Generator
    {
        $zip = new ZipArchive;

        if (! is_file($this->path) || $zip->open($this->path, ZipArchive::RDONLY) !== true) {
            throw SourceAborted::because('The Excel file '.basename($this->path).' could not be opened as a workbook.');
        }

        try {
            $sheet = $this->sheetPart($zip);
            $shared = $this->sharedStrings($zip);
        } finally {
            $zip->close();
        }

        $reader = new XMLReader;

        if (! $reader->open('zip://'.$this->path.'#'.$sheet)) {
            throw SourceAborted::because('The worksheet of '.basename($this->path).' could not be read.');
        }

        try {
            yield from $this->sheetRows($reader, $shared);
        } finally {
            $reader->close();
        }
    }

    /**
     * @param  list<string>  $shared
     * @return Generator<int, array<int, string>>
     */
    private function sheetRows(XMLReader $reader, array $shared): Generator
    {
        $cells = [];
        $rowNumber = 0;
        $column = 0;
        $type = null;
        $value = null;
        $inline = '';

        while ($reader->read()) {
            if ($reader->nodeType === XMLReader::ELEMENT) {
                switch ($reader->localName) {
                    case 'row':
                        $cells = [];
                        $column = 0;
                        $rowNumber = (int) ($reader->getAttribute('r') ?? $rowNumber + 1);

                        break;
                    case 'c':
                        $reference = $reader->getAttribute('r');
                        $column = $reference === null ? $column + 1 : self::columnNumber($reference);
                        $type = $reader->getAttribute('t');
                        $value = null;
                        $inline = '';

                        break;
                    case 'v':
                        $value = $reader->readString();

                        break;
                    case 't':
                        $inline .= $reader->readString();

                        break;
                }

                continue;
            }

            if ($reader->nodeType !== XMLReader::END_ELEMENT) {
                continue;
            }

            if ($reader->localName === 'c') {
                $text = $this->cellText($type, $value, $inline, $shared);

                if ($text !== '') {
                    $cells[$column] = $text;
                }
            } elseif ($reader->localName === 'row' && $cells !== []) {
                yield $rowNumber => $cells;
            }
        }
    }

    /**
     * @param  list<string>  $shared
     */
    private function cellText(?string $type, ?string $value, string $inline, array $shared): string
    {
        return match ($type) {
            's' => $value === null ? '' : ($shared[(int) $value] ?? ''),
            'inlineStr' => self::hexEscapes($inline),
            'str' => self::hexEscapes((string) $value),
            'b' => $value === '1' ? '1' : '0',
            'e' => '',
            default => self::number((string) $value),
        };
    }

    /**
     * A number as Excel stores it: whole numbers as they are, and a fraction without the trailing noise of its binary form.
     */
    private static function number(string $value): string
    {
        $value = trim($value);

        if ($value === '' || preg_match('/^-?\d+$/', $value) === 1 || ! is_numeric($value)) {
            return $value;
        }

        $text = rtrim(rtrim(sprintf('%.10F', (float) $value), '0'), '.');

        return $text === '-0' ? '0' : $text;
    }

    private static function columnNumber(string $reference): int
    {
        $number = 0;

        foreach (str_split((string) preg_replace('/[^A-Z]/', '', strtoupper($reference))) as $letter) {
            $number = $number * 26 + (ord($letter) - 64);
        }

        return $number;
    }

    /**
     * The worksheet part of the first sheet, or of the named sheet when `$sheetName` was given: the workbook names it by a
     * relationship id, and the relationships name the part.
     */
    private function sheetPart(ZipArchive $zip): string
    {
        $fallback = $this->sheetName === null && $zip->locateName('xl/worksheets/sheet1.xml') !== false ? 'xl/worksheets/sheet1.xml' : null;
        $workbook = $zip->getFromName('xl/workbook.xml');
        $relationships = $zip->getFromName('xl/_rels/workbook.xml.rels');

        if (is_string($workbook) && is_string($relationships)) {
            preg_match_all('#<sheet\b[^>]*>#', $workbook, $sheets);

            foreach ($sheets[0] as $tag) {
                if ($this->sheetName !== null && (preg_match('#\bname="([^"]*)"#', $tag, $name) !== 1 || html_entity_decode($name[1], ENT_QUOTES | ENT_XML1, 'UTF-8') !== $this->sheetName)) {
                    continue;
                }

                if (preg_match('#\s(?:\w+:)?id="([^"]+)"#', $tag, $sheet) !== 1) {
                    continue;
                }

                preg_match_all('#<Relationship\b[^>]*>#', $relationships, $tags);

                foreach ($tags[0] as $relationship) {
                    if (preg_match('#\bId="'.preg_quote($sheet[1], '#').'"#', $relationship) === 1 && preg_match('#\bTarget="([^"]+)"#', $relationship, $target) === 1) {
                        $part = ltrim($target[1], '/');

                        return str_starts_with($part, 'xl/') ? $part : 'xl/'.$part;
                    }
                }

                break;
            }
        }

        if ($fallback !== null) {
            return $fallback;
        }

        throw SourceAborted::because($this->sheetName === null
            ? 'The Excel file '.basename($this->path).' has no worksheet.'
            : 'The Excel file '.basename($this->path)." has no worksheet named '{$this->sheetName}'.");
    }

    /**
     * @return list<string>
     */
    private function sharedStrings(ZipArchive $zip): array
    {
        $xml = $zip->getFromName('xl/sharedStrings.xml');

        if (! is_string($xml) || $xml === '') {
            return [];
        }

        $reader = new XMLReader;
        $reader->XML($xml);
        $strings = [];
        $more = $reader->read();

        while ($more) {
            if ($reader->nodeType === XMLReader::ELEMENT && $reader->localName === 'si') {
                // A rich text string is several runs; the phonetic guide of East Asian text is not part of the text.
                $item = (string) preg_replace('#<rPh\b.*?</rPh>#s', '', $reader->readOuterXml());
                preg_match_all('#<t(?:\s[^>]*)?>(.*?)</t>#s', $item, $runs);
                $strings[] = self::unescape(implode('', $runs[1]));
                $more = $reader->next();

                continue;
            }

            $more = $reader->read();
        }

        $reader->close();

        return $strings;
    }

    /**
     * Text cut out of the raw XML of the shared strings still has its entities (`&amp;`).
     */
    private static function unescape(string $text): string
    {
        return self::hexEscapes(html_entity_decode($text, ENT_QUOTES | ENT_XML1, 'UTF-8'));
    }

    /**
     * Excel writes a character it cannot put in XML as `_x000D_`.
     */
    private static function hexEscapes(string $text): string
    {
        return (string) preg_replace_callback('/_x([0-9A-Fa-f]{4})_/', fn (array $match): string => mb_chr((int) hexdec($match[1]), 'UTF-8'), $text);
    }
}
