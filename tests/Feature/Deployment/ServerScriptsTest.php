<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Artisan;

/*
 * bin/vs-dry, bin/vs-live and bin/vs-cleanup call artisan commands by name, so a renamed command would only show on the server.
 */
it('only calls artisan commands that exist', function (string $script): void {
    $source = (string) file_get_contents(base_path("bin/{$script}"));

    preg_match_all('/^\s*(?:if\s+|SJ \| BR\)\s+)?step\s+([a-z]+:[a-z-]+)/m', $source, $matches);

    expect($matches[1])->not->toBeEmpty()
        ->and(array_values(array_diff($matches[1], array_keys(Artisan::all()))))->toBe([]);
})->with(['vs-dry', 'vs-live', 'vs-cleanup']);

it('keeps the server scripts on Unix line endings', function (string $script): void {
    expect((string) file_get_contents(base_path("bin/{$script}")))->not->toContain("\r");
})->with(['vs-lib.sh', 'vs-dry', 'vs-live', 'vs-cleanup']);

it('never writes to the catalogue from the dry run script', function (): void {
    preg_match_all('/^\s*step\s+.*$/m', (string) file_get_contents(base_path('bin/vs-dry')), $matches);

    expect($matches[0])->not->toBeEmpty()->each->toContain('--dry-run');
});
