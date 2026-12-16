<?php

declare(strict_types=1);

namespace App\Domain\VendorSync\Blackrock;

use App\Domain\VendorSync\Exceptions\SourceAborted;
use Closure;
use Illuminate\Http\Client\Factory as Http;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\File;
use Throwable;

/**
 * Saves Rodo's own web shop product data (rodo.co.uk) as the per SKU snapshot files the catalogue run reads
 * (`BlackrockSource::rodo()`), for the products that the brand's website has no page for. Rodo has authorised the use of its website
 * content. The shop is a single page app whose data comes from one public, anonymous GraphQL address that its robots.txt allows;
 * that is the only address this reads. It is still read politely: robots.txt is obeyed, the SKUs go in batches (one request each,
 * at most one request every `throttle_ms`), the client says what it is, and a SKU is fetched once (`$refresh` fetches the saved ones
 * again). A batch that fails is reported and the rest go on; only a `robots.txt` that forbids the address stops the run.
 */
final class BlackrockRodoFetcher
{
    /** The ids go in as literals (a SKU is letters, digits, `_` and `-` only, checked before it gets here), the form the shop answers. */
    private const string QUERY = '{ catalog { products(options: {ids: %s, ignoreGrouping: true, page: {index: 0, size: %d}}) { products {'
        .' id title description exists barCodes { code } attachments { type title url }'
        .' media { ... on ProductImage { large medium title } ... on ProductVideo { url } } } } } }';

    private float $lastRequest = 0.0;

    /**
     * @param  array<string, mixed>  $config  The `vendorsync.blackrock` config.
     */
    public function __construct(private readonly Http $http, private readonly array $config) {}

    /**
     * Fetch and save the product data of these SKUs: the ones not saved yet, or all of them when `$refresh`.
     *
     * @param  list<string>  $skus
     * @return array{saved: int, kept: int, missing: list<string>, failed: array<string, string>, total: int}
     */
    public function run(array $skus, bool $refresh = false, ?Closure $progress = null): array
    {
        $skus = array_values(array_unique(array_filter(array_map(strval(...), $skus), fn (string $sku): bool => preg_match('/^[A-Za-z0-9][A-Za-z0-9_\-]*$/', $sku) === 1)));
        $result = ['saved' => 0, 'kept' => 0, 'missing' => [], 'failed' => [], 'total' => count($skus)];

        if ($skus === []) {
            return $result;
        }

        $this->assertAllowed();

        $directory = $this->directory();
        File::ensureDirectoryExists($directory);

        $wanted = [];

        foreach ($skus as $sku) {
            if (! $refresh && is_file($directory.DIRECTORY_SEPARATOR.$sku.'.json')) {
                $result['kept']++;
            } else {
                $wanted[] = $sku;
            }
        }

        $size = max(1, min(100, (int) ($this->config['rodo']['batch_size'] ?? 100)));

        foreach (array_chunk($wanted, $size) as $batch) {
            try {
                $products = $this->products($batch);
            } catch (Throwable $exception) {
                foreach ($batch as $sku) {
                    $result['failed'][$sku] = $exception->getMessage();
                }

                $progress?->__invoke(count($batch), 0);

                continue;
            }

            $saved = 0;

            foreach ($batch as $sku) {
                $record = isset($products[$sku]) ? BlackrockRodoProduct::parse($products[$sku], $this->base()) : null;

                if ($record === null) {
                    $result['missing'][] = $sku;

                    continue;
                }

                $record['fetched_at'] = now()->toIso8601String();
                File::put($directory.DIRECTORY_SEPARATOR.$sku.'.json', (string) json_encode($record, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
                $saved++;
            }

            $result['saved'] += $saved;
            $progress?->__invoke(count($batch), $saved);
        }

        return $result;
    }

    /**
     * @param  list<string>  $ids
     * @return array<string, array<string, mixed>> The shop's products by SKU, those it knows.
     */
    private function products(array $ids): array
    {
        $gap = (int) ($this->config['rodo']['throttle_ms'] ?? 500) / 1000;
        $wait = $this->lastRequest + $gap - microtime(true);

        if ($wait > 0) {
            usleep((int) ($wait * 1_000_000));
        }

        $this->lastRequest = microtime(true);
        $response = $this->request()->asJson()->post($this->endpoint(), [
            'query' => sprintf(self::QUERY, json_encode($ids), count($ids)),
        ]);

        if (! $response->successful()) {
            throw new \RuntimeException("HTTP {$response->status()}");
        }

        $json = $response->json();

        if (! is_array($json) || isset($json['errors']) || ! is_array($json['data']['catalog']['products']['products'] ?? null)) {
            throw new \RuntimeException('the shop did not return product data: '.mb_substr((string) json_encode($json['errors'] ?? $json), 0, 200));
        }

        $products = [];

        foreach ($json['data']['catalog']['products']['products'] as $product) {
            if (is_array($product) && is_string($product['id'] ?? null)) {
                $products[$product['id']] = $product;
            }
        }

        return $products;
    }

    private function assertAllowed(): void
    {
        $response = $this->request()->get($this->base().'/robots.txt');

        if ($response->status() === 404) {
            return;
        }

        if (! $response->successful()) {
            throw SourceAborted::because("The Rodo robots.txt could not be read (HTTP {$response->status()}), so the web shop was not read.");
        }

        $path = (string) parse_url($this->endpoint(), PHP_URL_PATH);

        if (! BlackrockRobots::allows($response->body(), (string) ($this->config['rodo']['user_agent'] ?? ''), $path)) {
            throw SourceAborted::because("The Rodo robots.txt does not allow {$path}, so the web shop was not read.");
        }
    }

    private function request(): PendingRequest
    {
        return $this->http
            ->withUserAgent((string) ($this->config['rodo']['user_agent'] ?? 'CatalogueSync/1.0'))
            ->timeout((int) ($this->config['rodo']['timeout_seconds'] ?? 30));
    }

    private function endpoint(): string
    {
        return (string) ($this->config['rodo']['api_url'] ?? '');
    }

    private function base(): string
    {
        return rtrim((string) ($this->config['rodo']['base_url'] ?? ''), '/');
    }

    private function directory(): string
    {
        return (string) ($this->config['rodo']['path'] ?? storage_path('app/vendorsync/blackrock/rodo'));
    }
}
