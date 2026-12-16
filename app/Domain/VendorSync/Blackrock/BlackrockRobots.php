<?php

declare(strict_types=1);

namespace App\Domain\VendorSync\Blackrock;

/**
 * Reads a robots.txt: the rules of the group named for this client, or of the `*` group when there is none. The longest matching
 * rule wins and an allow wins a tie. Pure: it gets the file's text.
 */
final class BlackrockRobots
{
    public static function allows(string $robots, string $agent, string $path): bool
    {
        $agent = mb_strtolower($agent);
        $groups = [];
        $current = [];
        $collecting = false;

        foreach (preg_split('/\R/', $robots) ?: [] as $line) {
            $line = trim((string) preg_replace('/#.*$/', '', $line));

            if (! str_contains($line, ':')) {
                continue;
            }

            [$field, $value] = array_map('trim', explode(':', $line, 2));
            $field = mb_strtolower($field);

            if ($field === 'user-agent') {
                if (! $collecting) {
                    $current = [];
                }

                $current[] = mb_strtolower($value);
                $collecting = true;

                continue;
            }

            if ($collecting) {
                foreach ($current as $name) {
                    $groups[$name] ??= [];
                }

                $collecting = false;
            }

            if (in_array($field, ['allow', 'disallow'], true) && $value !== '') {
                foreach ($current as $name) {
                    $groups[$name][] = [$field, $value];
                }
            }
        }

        $rules = $groups[$agent] ?? $groups['*'] ?? [];
        $best = ['allow', ''];

        foreach ($rules as [$type, $prefix]) {
            if (! str_starts_with($path, $prefix)) {
                continue;
            }

            if (strlen($prefix) > strlen($best[1]) || (strlen($prefix) === strlen($best[1]) && $type === 'allow')) {
                $best = [$type, $prefix];
            }
        }

        return $best[0] === 'allow';
    }
}
