<?php

declare(strict_types=1);

namespace App\Domain\VendorSync\Portwest;

use App\Domain\VendorSync\Blackrock\BlackrockRobots;
use App\Domain\VendorSync\Exceptions\SourceAborted;
use Closure;
use Illuminate\Http\Client\Factory as Http;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\File;
use RuntimeException;
use Throwable;

/**
 * Saves the product pages of portwest.com that the one-off Portwest import lists (`vendorsync.portwest.products`, one page for each
 * style and colour) as the snapshot files `PortwestSource` reads. It asks for nothing else: no sitemap, no search, no crawl. It is
 * still polite: `robots.txt` is obeyed, there is at most one request every `throttle_ms`, the client says what it is, and a page
 * already saved is not fetched again unless `$refresh`. A page that cannot be read or parsed is reported and the rest go on; only a
 * `robots.txt` that forbids the product pages stops the run.
 */
final class PortwestPageFetcher
{
    private float $lastRequest = 0.0;

    /**
     * @param  array<string, mixed>  $config  The `vendorsync.portwest` config.
     */
    public function __construct(private readonly Http $http, private readonly array $config) {}

    /**
     * `unlisted` names, by style, the colour and fit codes a fetched page offers that the config does not list, so a colour is
     * never left out without anyone knowing.
     *
     * @return array{saved: int, kept: int, failed: array<string, string>, total: int, unlisted: array<string, list<string>>}
     */
    public function run(bool $refresh = false, ?Closure $progress = null): array
    {
        $directory = $this->directory();
        File::ensureDirectoryExists($directory);

        $pages = $this->pages();
        $result = ['saved' => 0, 'kept' => 0, 'failed' => [], 'total' => count($pages), 'unlisted' => []];

        if ($pages === []) {
            return $result;
        }

        $this->assertAllowed();

        foreach ($pages as $name => $url) {
            $file = $directory.DIRECTORY_SEPARATOR.$name.'.json';

            if (! $refresh && is_file($file)) {
                $result['kept']++;

                continue;
            }

            try {
                $page = PortwestPage::parse($this->get($url), $url);
            } catch (Throwable $exception) {
                $result['failed'][$url] = $exception->getMessage();
                $progress?->__invoke($url, false);

                continue;
            }

            if ($page === null) {
                $result['failed'][$url] = 'no product heading on the page';
                $progress?->__invoke($url, false);

                continue;
            }

            $listed = array_map(strtoupper(...), (array) ($this->config['products'][$page['code']]['colours'] ?? []));
            $offered = array_unique([...$page['swatches'], ...array_keys($page['fits'])]);

            foreach (array_diff($offered, $listed) as $other) {
                $result['unlisted'][$page['code']][] = $other;
            }

            $page['fetched_at'] = now()->toIso8601String();
            File::put($file, (string) json_encode($page, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
            $result['saved']++;
            $progress?->__invoke($url, true);
        }

        return $result;
    }

    /**
     * The page address of every listed style and colour, by snapshot file name.
     *
     * @return array<string, string>
     */
    public function pages(): array
    {
        $pages = [];

        foreach ((array) ($this->config['products'] ?? []) as $code => $item) {
            foreach ((array) ($item['colours'] ?? []) as $colourCode) {
                $pages[PortwestPage::fileName((string) $code, (string) $colourCode)] = $this->base().'/products/view/'.strtoupper((string) $code).'/'.strtoupper((string) $colourCode);
            }
        }

        return $pages;
    }

    /**
     * robots.txt: the rules of the `*` group (and of this client's own name when it has a group). A site with no robots.txt (404)
     * allows everything; one that cannot be read at all is not guessed at.
     */
    private function assertAllowed(): void
    {
        $response = $this->request()->get($this->base().'/robots.txt');

        if ($response->status() === 404) {
            return;
        }

        if (! $response->successful()) {
            throw SourceAborted::because("The Portwest robots.txt could not be read (HTTP {$response->status()}), so the website was not fetched.");
        }

        if (! BlackrockRobots::allows($response->body(), $this->agent(), '/products/view/x/y')) {
            throw SourceAborted::because('The Portwest robots.txt does not allow the product pages, so the website was not fetched.');
        }
    }

    private function get(string $url): string
    {
        $gap = (int) ($this->config['web']['throttle_ms'] ?? 1000) / 1000;
        $wait = $this->lastRequest + $gap - microtime(true);

        if ($wait > 0) {
            usleep((int) ($wait * 1_000_000));
        }

        $this->lastRequest = microtime(true);
        $response = $this->request()->get($url);

        if (! $response->successful()) {
            throw new RuntimeException("HTTP {$response->status()}");
        }

        return $response->body();
    }

    private function request(): PendingRequest
    {
        return $this->http
            ->withUserAgent($this->agent())
            ->timeout((int) ($this->config['web']['timeout_seconds'] ?? 20));
    }

    private function agent(): string
    {
        return (string) ($this->config['web']['user_agent'] ?? 'CatalogueSync/1.0');
    }

    private function base(): string
    {
        return rtrim((string) ($this->config['web']['base_url'] ?? 'https://www.portwest.com'), '/');
    }

    private function directory(): string
    {
        return (string) ($this->config['web']['path'] ?? storage_path('app/vendorsync/portwest/web'));
    }
}
