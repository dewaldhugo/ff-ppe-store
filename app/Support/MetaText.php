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
    /**
     * As many whole sentences from the start of the text as fit in the limit, so a description ends on a full stop
     * instead of an ellipsis. When even the first sentence is too long it is truncated at a word boundary.
     */
    public static function sentences(string $text, int $limit): string
    {
        $text = trim((string) preg_replace('/\s+/u', ' ', $text));
        $kept = '';

        foreach (preg_split('/(?<=[.!?])\s+/u', $text) ?: [] as $sentence) {
            $next = $kept === '' ? $sentence : $kept.' '.$sentence;

            if (mb_strlen($next) > $limit) {
                break;
            }

            $kept = $next;
        }

        return $kept !== '' ? $kept : self::truncate($text, $limit);
    }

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
