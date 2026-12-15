<?php

declare(strict_types=1);

namespace App\Domain\VendorSync\Blackrock;

use App\Domain\VendorSync\Exceptions\SourceAborted;
use Closure;
use Illuminate\Http\Client\Factory as Http;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\File;
use RuntimeException;
use Throwable;

/**
 * Saves the product pages of blackrockworkwear.com as the snapshot files the catalogue run reads (`BlackrockSource::pages()`).
 * Rodo has authorised the use of the site's content. It is still read politely: the product addresses come from the site's own
 * sitemap, `robots.txt` is obeyed, there is at most one request every `throttle_ms`, the client says what it is, and a page is
 * fetched once (`$refresh` fetches the ones already saved again). A page that cannot be read or parsed is reported and the rest
 * go on; only an unreachable sitemap or a `robots.txt` that forbids the product pages stops the run.
 */
final class BlackrockPageFetcher
{
    private float $lastRequest = 0.0;

    /**
     * @param  array<string, mixed>  $config  The `vendorsync.blackrock` config.
     */
    public function __construct(private readonly Http $http, private readonly array $config) {}

    /**
     * Fetch and save the product pages, up to `$limit` pages that are not saved yet (every page when `$refresh`).
     *
     * @return array{saved: int, kept: int, failed: array<string, string>, total: int}
     */
    public function run(?int $limit = null, bool $refresh = false, ?Closure $progress = null): array
    {
        $directory = $this->directory();
        File::ensureDirectoryExists($directory);

        $urls = $this->productUrls();
        $result = ['saved' => 0, 'kept' => 0, 'failed' => [], 'total' => count($urls)];

        foreach ($urls as $url) {
            $slug = BlackrockPage::slug($url);
            $file = $directory.DIRECTORY_SEPARATOR.$slug.'.json';

            if (preg_match('/^[a-z0-9][a-z0-9_\-]*$/i', $slug) !== 1) {
                $result['failed'][$url] = 'not a usable page name';

                continue;
            }

            if (! $refresh && is_file($file)) {
                $result['kept']++;

                continue;
            }

            if ($limit !== null && $limit <= $result['saved'] + count($result['failed'])) {
                break;
            }

            try {
                $page = BlackrockPage::parse($this->get($url), $url);
            } catch (Throwable $exception) {
                $result['failed'][$url] = $exception->getMessage();
                $progress?->__invoke($url, false);

                continue;
            }

            if ($page === null) {
                $result['failed'][$url] = 'no product title on the page';
                $progress?->__invoke($url, false);

                continue;
            }

            $page['fetched_at'] = now()->toIso8601String();
            File::put($file, (string) json_encode($page, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
            $result['saved']++;
            $progress?->__invoke($url, true);
        }

        return $result;
    }

    /**
     * The product page addresses of the sitemap, on the site's own host only.
     *
     * @return list<string>
     */
    public function productUrls(): array
    {
        $base = $this->base();
        $this->assertAllowed($base);

        $xml = $this->get($base.'/sitemap.xml');
        $host = parse_url($base, PHP_URL_HOST);
        $urls = [];

        if (preg_match_all('#<loc>\s*([^<\s]+)\s*</loc>#i', $xml, $matches) > 0) {
            foreach ($matches[1] as $loc) {
                $loc = html_entity_decode($loc, ENT_QUOTES | ENT_XML1);

                if (parse_url($loc, PHP_URL_HOST) === $host && str_starts_with((string) parse_url($loc, PHP_URL_PATH), '/product/')) {
                    $urls[$loc] = true;
                }
            }
        }

        if ($urls === []) {
            throw SourceAborted::because("The Blackrock sitemap at {$base}/sitemap.xml lists no product pages.");
        }

        return array_map(strval(...), array_keys($urls));
    }

    /**
     * robots.txt: the rules of the `*` group (and of this client's own name when it has a group). The longest matching rule wins and
     * an allow wins a tie. A site with no robots.txt (404) allows everything; one that cannot be read at all is not guessed at.
     */
    private function assertAllowed(string $base): void
    {
        $response = $this->request()->get($base.'/robots.txt');

        if ($response->status() === 404) {
            return;
        }

        if (! $response->successful()) {
            throw SourceAborted::because("The Blackrock robots.txt could not be read (HTTP {$response->status()}), so the website was not fetched.");
        }

        if (! $this->pathAllowed($response->body(), '/product/x') || ! $this->pathAllowed($response->body(), '/sitemap.xml')) {
            throw SourceAborted::because('The Blackrock robots.txt does not allow the product pages or the sitemap, so the website was not fetched.');
        }
    }

    private function pathAllowed(string $robots, string $path): bool
    {
        $agent = mb_strtolower((string) ($this->config['web']['user_agent'] ?? ''));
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

    private function get(string $url): string
    {
        $gap = (int) ($this->config['web']['throttle_ms'] ?? 250) / 1000;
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
            ->withUserAgent((string) ($this->config['web']['user_agent'] ?? 'CatalogueSync/1.0'))
            ->timeout((int) ($this->config['web']['timeout_seconds'] ?? 20));
    }

    private function base(): string
    {
        return rtrim((string) ($this->config['web']['base_url'] ?? ''), '/');
    }

    private function directory(): string
    {
        return (string) ($this->config['web']['path'] ?? storage_path('app/vendorsync/blackrock/web'));
    }
}
