<?php

declare(strict_types=1);

namespace App\Domain\Catalogue\Home;

use App\Models\HomeIntro;
use Illuminate\Support\Facades\Schema;

/**
 * The heading and paragraphs under the home page hero. They are edited in the admin (Website Content, Home intro) and kept in
 * `home_intros`; while nothing has been saved there the words of config/homepage.php (`intro`) are shown, so the section is never
 * empty. Everything is plain text and escaped where it is shown. In the admin text a blank line starts a new paragraph.
 */
final class HomeIntroContent
{
    /** @return array{heading: string, paragraphs: list<string>} */
    public function get(): array
    {
        $saved = $this->saved();

        if ($saved !== null) {
            return ['heading' => $saved->heading, 'paragraphs' => self::paragraphs((string) $saved->body)];
        }

        return $this->defaults();
    }

    /** @return array{heading: string, paragraphs: list<string>} */
    public function defaults(): array
    {
        $intro = (array) config('homepage.intro', []);

        return [
            'heading' => (string) ($intro['heading'] ?? ''),
            'paragraphs' => array_values(array_filter(array_map(
                fn ($paragraph): string => trim((string) $paragraph),
                (array) ($intro['paragraphs'] ?? []),
            ), fn (string $paragraph): bool => $paragraph !== '')),
        ];
    }

    /**
     * The paragraphs of a text: split on blank lines, trimmed, empty ones dropped.
     *
     * @return list<string>
     */
    public static function paragraphs(string $text): array
    {
        $parts = preg_split('/\R\s*\R/', str_replace("\r\n", "\n", trim($text))) ?: [];

        return array_values(array_filter(array_map(trim(...), $parts), fn (string $part): bool => $part !== ''));
    }

    private function saved(): ?HomeIntro
    {
        if (! Schema::hasTable('home_intros')) {
            return null;
        }

        return HomeIntro::query()->orderBy('id')->first();
    }
}
