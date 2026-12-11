<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Truncates catalogue-derived text (a product title built from a vendor name
 * plus brand, a short description) to a sensible length for a <title> or meta
 * description tag, at a word boundary. Hand-written copy on static pages is
 * never passed through this: it is already the length the client approved.
 */
final class MetaText
{
    public static function truncate(string $text, int $limit): string
    {
        $text = trim($text);

        if (mb_strlen($text) <= $limit) {
            return $text;
        }

        $truncated = mb_substr($text, 0, $limit - 1);
        $lastSpace = mb_strrpos($truncated, ' ');

        if ($lastSpace !== false) {
            $truncated = mb_substr($truncated, 0, $lastSpace);
        }

        return rtrim($truncated, " \t\n\r\0\x0B.,;:-").'…';
    }
}
