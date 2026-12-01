<?php

declare(strict_types=1);

namespace App\Domain\VendorSync\Import;

use App\Domain\VendorSync\Contracts\VendorMapper;
use App\Domain\VendorSync\Contracts\VendorSource;
use App\Domain\VendorSync\Data\NormalisedProduct;
use App\Domain\VendorSync\Data\NormalisedVariant;
use App\Domain\VendorSync\Data\RawRecord;
use App\Domain\VendorSync\Data\SourceBatch;
use App\Domain\VendorSync\Exceptions\SourceAborted;
use App\Domain\VendorSync\Models\SyncRun;
use App\Domain\VendorSync\Models\Vendor;
use App\Domain\VendorSync\Models\VendorProduct;
use App\Domain\VendorSync\Normalisers\PricingRules;
use App\Domain\VendorSync\Support\RequestTimer;
use Closure;
use Generator;
use Illuminate\Contracts\Container\Container;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\File;
use Lunar\Models\Brand;
use Lunar\Models\Product;
use Throwable;

/**
 * Runs one vendor's catalogue import:
 * source -> raw store -> mapper -> writer -> batch reindex.
 *
 * Streaming: the source yields one product at a time and each product goes
 * fetch -> trim -> hash -> map -> write (or, in a dry run, record) before
 * the next one is fetched. Nothing accumulates payloads, DTOs or responses
 * across products, so memory stays flat whatever the catalogue size. What
 * does accumulate is small and bounded per product: the vendor's product
 * IDs (for discontinuation), the Lunar product IDs to reindex, and the
 * report's counters.
 *
 * The same code serves every vendor. Sources and mappers are resolved from
 * the container as `vendorsync.source.{CODE}` and `vendorsync.mapper.{CODE}`.
 */
final class CatalogueImporter
{
    public const string TYPE = 'catalogue';

    /** Stop sending products to the search index after this many failed chunks in a row. */
    private const int REINDEX_MAX_CONSECUTIVE_FAILURES = 3;

    private float $startedAt = 0.0;

    private AcceptedPrices $accepted;

    /** Set for a test run that reads only the first N records of the source (`--limit`). Null for a normal run. */
    private ?int $limit = null;

    public function __construct(
        private readonly Container $container,
        private readonly RunRecorder $runs,
        private readonly RawStore $rawStore,
        private readonly RequestTimer $timer,
        private readonly PriceChangeGuard $guard,
        private readonly CurrencyGuard $currency,
    ) {}

    /**
     * @param  bool  $dryRun  Run everything except the writes: the database is not touched and no file is archived.
     * @param  bool  $force  Reprocess products whose payload is unchanged.
     * @param  (Closure(string, int, int): void)|null  $onProduct  Called once per record the source yields, with its
     *                                                             display name, how many have been seen so far
     *                                                             (1-based) and the total the source reported. Pure
     *                                                             progress output: never affects what is imported.
     * @param  int|null  $limit  Read only the first N records of the source: a test run. Products the run does not reach are not
     *                           counted as missing from the feed, the safety threshold is not applied, and the run is never the
     *                           baseline of a later run's threshold (it records `limit` in its stats).
     */
    public function run(string $vendorCode, bool $dryRun = false, bool $force = false, ?VendorSource $source = null, AcceptedPrices $accepted = new AcceptedPrices, ?Closure $onProduct = null, ?int $limit = null): RunReport
    {
        $code = strtoupper($vendorCode);
        $source ??= $this->container->make("vendorsync.source.{$code}");
        /** @var VendorMapper $mapper */
        $mapper = $this->container->make("vendorsync.mapper.{$code}");

        $this->accepted = $accepted;
        $this->limit = $limit !== null && $limit > 0 ? $limit : null;
        $this->timer->reset();
        $this->startedAt = microtime(true);

        return $dryRun
            ? $this->dryRun($code, $source, $mapper, $force, $onProduct)
            : $this->realRun($code, $source, $mapper, $force, $onProduct);
    }

    /**
     * A run takes the lock for its vendor and type, and releases it when it
     * ends, however it ends. A second run while it is held is refused and
     * leaves no record. Taking the lock also fails any earlier run of this
     * vendor that is still marked running: the lock proves nothing else is.
     */
    private function realRun(string $code, VendorSource $source, VendorMapper $mapper, bool $force, ?Closure $onProduct): RunReport
    {
        $vendor = $this->runs->vendor($code);
        $lock = $this->runs->lock($vendor, self::TYPE);

        if ($lock === null) {
            return (new RunReport($code, self::TYPE))->finish(
                RunReport::ABORTED,
                "Another catalogue run for {$code} is already running. This run was not started.",
            );
        }

        try {
            return $this->performRealRun($code, $vendor, $source, $mapper, $force, $onProduct);
        } finally {
            $lock->release();
        }
    }

    private function performRealRun(string $code, Vendor $vendor, VendorSource $source, VendorMapper $mapper, bool $force, ?Closure $onProduct): RunReport
    {
        $report = new RunReport($code, self::TYPE);
        $run = $this->runs->start($vendor, self::TYPE);

        try {
            $batch = $this->limited($source->fetch());

            // Decided from the product count, before any detail is fetched. A test run reads too few records for it to mean anything.
            if ($this->limit === null) {
                $this->assertEnoughProducts($vendor, $batch);
            }

            // A fresh writer per run: it memoises option values and settings.
            /** @var CatalogueWriter $writer */
            $writer = $this->container->make(CatalogueWriter::class);

            // Bulk writers must not sync to search row by row (see CLAUDE.md).
            Product::withoutSyncingToSearch(function () use ($vendor, $batch, $mapper, $writer, $report, $force, $run, $onProduct): void {
                Brand::withoutSyncingToSearch(function () use ($vendor, $batch, $mapper, $writer, $report, $force, $run, $onProduct): void {
                    $this->process($vendor, $batch, $mapper, $writer, $report, $force, $run, $onProduct);
                });
            });

            // The source archives what it has processed. A test run did not process the whole file, so it must stay.
            if ($this->limit === null) {
                $source->completed();
            }
            $report->finish(RunReport::SUCCEEDED);
        } catch (SourceAborted $exception) {
            $report->finish(RunReport::ABORTED, $exception->getMessage());
        } catch (Throwable $exception) {
            report($exception);
            $report->finish(RunReport::FAILED, class_basename($exception).': '.$exception->getMessage());
        }

        // One batch reindex for everything the run wrote. It comes before the
        // run is recorded: an indexing failure marks the run failed, which
        // is what sends the alert.
        $this->reindex($vendor, $report);

        $this->stats($report);

        // The full lists of held prices and held currency flips are never
        // capped, so they go to a file that the run record points to.
        if ($report->held !== [] || $report->heldCurrency !== [] || $report->currencyDiagnostics !== []) {
            $this->saveReport($report, 'held');
        }

        $this->runs->finish($run, $report);

        return $report;
    }

    /**
     * Everything except the writes. Each product is fetched, mapped and
     * compared with what is in the database, then only counted. The
     * database is read, never written. Rules that only the writer applies
     * (a cross-vendor EAN duplicate) are not evaluated.
     */
    private function dryRun(string $code, VendorSource $source, VendorMapper $mapper, bool $force, ?Closure $onProduct): RunReport
    {
        $report = new RunReport($code, self::TYPE, dryRun: true);

        try {
            $vendor = Vendor::query()->where('code', $code)->first();
            $batch = $this->limited($source->fetch());

            if ($vendor !== null && $this->limit === null) {
                $this->assertEnoughProducts($vendor, $batch);
            }

            $this->process($vendor, $batch, $mapper, null, $report, $force, null, $onProduct);
            $report->finish(RunReport::SUCCEEDED);
        } catch (SourceAborted $exception) {
            $report->finish(RunReport::ABORTED, $exception->getMessage());
        } catch (Throwable $exception) {
            report($exception);
            $report->finish(RunReport::FAILED, class_basename($exception).': '.$exception->getMessage());
        }

        $this->stats($report);

        return $this->saveReport($report);
    }

    /**
     * Where the run's time went: waiting for the vendor's API, waiting on
     * our own throttle, and our own processing (mapping and database).
     */
    private function stats(RunReport $report): void
    {
        $api = $this->timer->stats();
        $elapsed = microtime(true) - $this->startedAt;

        $report->stats = [
            'api_requests' => $api['requests'],
            'api_response_seconds' => $api['response_seconds'],
            'api_average_response_ms' => $api['average_response_ms'],
            'throttle_wait_seconds' => $api['wait_seconds'],
            'processing_seconds' => round(max(0.0, $elapsed - $api['response_seconds'] - $api['wait_seconds']), 3),
            'elapsed_seconds' => round($elapsed, 3),
            'peak_memory_mb' => round(memory_get_peak_usage(true) / 1048576, 1),
            ...$report->fetchCounts(),
            // Recorded only for a test run: RunRecorder::lastSuccessful() skips such a run.
            ...($this->limit === null ? [] : ['limit' => $this->limit]),
        ];
    }

    /**
     * A test run sees only the first records of the source. The source's own generator is left unfinished, so it releases its
     * files as soon as this one is.
     */
    private function limited(SourceBatch $batch): SourceBatch
    {
        if ($this->limit === null) {
            return $batch;
        }

        return new SourceBatch(min($batch->total, $this->limit), $this->take($batch->records, $this->limit));
    }

    /**
     * @param  iterable<RawRecord>  $records
     * @return Generator<int, RawRecord>
     */
    private function take(iterable $records, int $limit): Generator
    {
        $taken = 0;

        foreach ($records as $record) {
            if ($taken++ >= $limit) {
                return;
            }

            yield $record;
        }
    }

    /**
     * Safety threshold: a feed with far fewer products than last time is
     * more likely broken than true. Abort before writing anything.
     */
    private function assertEnoughProducts(Vendor $vendor, SourceBatch $batch): void
    {
        $previous = $this->runs->lastSuccessful($vendor, self::TYPE);

        if ($previous === null || $previous->seen === 0) {
            return;
        }

        $threshold = (int) config('vendorsync.safety_threshold_percent', 70);

        if ($batch->total * 100 < $previous->seen * $threshold) {
            throw SourceAborted::because(
                "Safety threshold: the feed has {$batch->total} products, fewer than {$threshold}% of the {$previous->seen} seen by the previous successful run. Nothing was written.",
            );
        }
    }

    /**
     * @param  CatalogueWriter|null  $writer  Null in a dry run.
     */
    private function process(?Vendor $vendor, SourceBatch $batch, VendorMapper $mapper, ?CatalogueWriter $writer, RunReport $report, bool $force, ?SyncRun $run, ?Closure $onProduct): void
    {
        // Vendor product IDs still in the feed and in scope. Strings only.
        $present = [];

        foreach ($batch->records as $record) {
            $report->seen++;

            if ($onProduct !== null) {
                $onProduct($record->name ?? $record->externalId, $report->seen, $batch->total);
            }

            if ($this->record($vendor, $record, $mapper, $writer, $report, $force, $run)) {
                // A product line listed under several IDs is present under each.
                foreach ($record->externalIds() as $externalId) {
                    $present[$externalId] = true;
                }
            }

            // The payload and everything mapped from it is released here,
            // before the source fetches the next product.
            unset($record);
        }

        if ($vendor === null) {
            return;
        }

        // A test run did not look at the whole feed, so nothing it did not reach is missing from it.
        if ($this->limit === null) {
            $this->discontinueMissing($vendor, $present, $writer, $report);
        }

        if ($writer !== null && $report->created + $report->updated > 0) {
            $writer->associate($vendor);
        }
    }

    /**
     * Returns true when the product is still in the feed and in scope, so
     * it must not be treated as discontinued.
     */
    private function record(
        ?Vendor $vendor,
        RawRecord $record,
        VendorMapper $mapper,
        ?CatalogueWriter $writer,
        RunReport $report,
        bool $force,
        ?SyncRun $run,
    ): bool {
        $code = $report->vendorCode;

        // Re-fetches and recoveries are counted for every record, including
        // one that could not be fetched at all.
        if ($record->fetch !== null) {
            $report->addFetch($record->fetch);
        }

        if ($record->error !== null) {
            // Could not be fetched: not proof that the product is gone.
            $report->error("{$code} product {$record->externalId}: {$record->error}");

            return true;
        }

        if ($record->outOfScope !== null) {
            $this->outOfScope($report, $record->outOfScope);

            return false;
        }

        try {
            if ($writer !== null && $vendor !== null) {
                $this->rawStore->put($vendor, $record, $run?->id);
            }

            $result = $mapper->map($record);
        } catch (Throwable $exception) {
            $report->error("{$code} product {$record->externalId}: ".class_basename($exception).': '.$exception->getMessage());

            return true;
        }

        foreach ($result->messages as $message) {
            $report->message($message);
        }

        foreach ($result->facts as [$group, $value]) {
            $report->tally($group, $value);
        }

        if ($result->outOfScope !== null) {
            $this->outOfScope($report, $result->outOfScope);

            return false;
        }

        if ($result->product === null) {
            $report->error($result->error ?? "{$code} product {$record->externalId} could not be mapped.");

            return true;
        }

        // The payload and the pricing rules together: a changed markup or
        // rule version makes every stored hash stale, so products reprice once.
        $hash = hash('sha256', $record->hash().'|'.PricingRules::fingerprint($code));

        // One small row per product, looked up by ID. No list of links is held.
        // A product line listed under several IDs has one link for each, on one
        // Lunar product; the primary one (lowest id) carries the sync state.
        $links = $vendor === null ? collect() : VendorProduct::query()
            ->where('vendor_id', $vendor->id)
            ->whereIn('vendor_product_id', $record->externalIds())
            ->get(['id', 'product_id', 'vendor_product_id']);

        $link = null;

        if ($links->isNotEmpty()) {
            $productIds = $links->pluck('product_id')->unique();

            if ($productIds->count() > 1) {
                // Not written: it would put one vendor SKU on two products.
                $report->error(sprintf(
                    '%s: vendor product IDs %s are one product line but are on different Lunar products (%s); left as they are. Run: php artisan vendorsync:merge-splits %s',
                    $result->product->label,
                    implode(', ', $record->externalIds()),
                    $productIds->implode(', '),
                    $code,
                ));

                return true;
            }

            $link = VendorProduct::query()
                ->where('vendor_id', $vendor->id)
                ->where('product_id', $productIds->first())
                ->orderBy('id')
                ->first(['id', 'product_id', 'payload_hash', 'missed_runs', 'draft_reasons']);
        }

        // Every ID of the line has its link, or the record is not unchanged.
        $linked = $links->count() === count($record->externalIds());

        // No importable variant remains. A product that already exists is
        // drafted by the writer; one that does not exist cannot be created
        // in contract shape without a variant, so it is reported instead.
        if ($result->product->variants === [] && $link === null) {
            $report->error("{$result->product->label}: no importable variant (".implode(', ', $result->product->draftReasons).'); product not created.');

            return true;
        }

        $wasMissing = in_array(DraftReason::MISSING_FROM_FEED, $link?->draft_reasons ?? [], true);

        if ($link !== null && $linked && ! $force && ! $wasMissing && $link->payload_hash === $hash) {
            $report->unchanged++;
            $this->countNonGbp($report, $record, $result->product, []);

            if ($writer !== null) {
                VendorProduct::query()
                    ->where('vendor_id', $vendor->id)
                    ->whereIn('vendor_product_id', $record->externalIds())
                    ->where('missed_runs', '>', 0)
                    ->update(['missed_runs' => 0]);
            }

            return true;
        }

        if ($writer === null || $vendor === null) {
            // Dry run: record what a real run would do.
            $flips = $link !== null && $vendor !== null ? $this->currency->evaluate($vendor, $result->product, $link->product_id) : [];
            $current = $this->currency->reasons($result->product, $flips);
            $reasons = [...$current, ...($link === null ? [DraftReason::NO_IMAGE] : [])];
            $this->count($report, $result->product, $link === null, $reasons === [] ? 'published' : 'draft', $reasons);
            $this->countNonGbp($report, $record, $result->product, $flips);

            if ($link !== null && $vendor !== null) {
                $this->hold($report, $result->product, $this->guard->evaluate($vendor, $result->product, $link->draft_reasons ?? [], $link->product_id, $this->accepted, $current), dryRun: true);
                $this->holdCurrency($report, $result->product, array_values($flips), dryRun: true);
            }

            return true;
        }

        try {
            $written = $writer->write($vendor, $result->product, $hash, $this->accepted);
        } catch (Throwable $exception) {
            $report->error("{$code} product {$record->externalId}: ".$exception->getMessage());

            return true;
        }

        $report->productIds[] = $written->productId;

        foreach ($written->messages as $message) {
            $report->message($message);
        }

        $this->count($report, $result->product, $written->created, $written->status, $written->draftReasons);
        $this->countNonGbp($report, $record, $result->product, $written->heldCurrency);
        $this->hold($report, $result->product, $written->held, dryRun: false);
        $this->holdCurrency($report, $result->product, $written->heldCurrency, dryRun: false);

        return true;
    }

    /**
     * Counted for every product seen, changed or not, so each run's report shows
     * how many variants still wait for a GBP price. A variant held at its stored
     * GBP price is not waiting for one: it is counted as held currency instead.
     *
     * @param  array<string, HeldCurrency>|list<HeldCurrency>  $held
     */
    private function countNonGbp(RunReport $report, RawRecord $record, NormalisedProduct $product, array $held): void
    {
        $heldSkus = [];

        foreach ($held as $entry) {
            $heldSkus[$entry->vendorSku] = true;
        }

        $open = array_filter(
            $product->variants,
            fn (NormalisedVariant $variant): bool => $variant->nonGbpCurrency !== null && ! isset($heldSkus[$variant->vendorSku]),
        );

        if ($open !== []) {
            $report->nonGbpProducts++;
            $report->nonGbpVariants += count($open);
        }

        // A product that is still not in GBP after its re-fetches goes to the
        // vendor with the currency fields and response headers of every attempt.
        // Only when the mapper agrees it has a non-GBP variant, so a SKU the
        // mapper would drop anyway never produces an entry.
        if ($record->fetch?->diagnostics === null || ($open === [] && $heldSkus === [])) {
            return;
        }

        $report->currencyDiagnostics[] = [
            'vendor_product_id' => $product->vendorProductId,
            'product' => $product->name,
            'outcome' => match (true) {
                $heldSkus !== [] && $open !== [] => 'held_and_unpriced',
                $heldSkus !== [] => 'held',
                default => 'unpriced_non_gbp_price',
            },
            'held_skus' => count($heldSkus),
            'unpriced_skus' => count($open),
            'attempts' => $record->fetch->diagnostics,
        ];
    }

    /**
     * One report line per product, and every held variant in the full list.
     *
     * @param  list<HeldCurrency>  $held
     */
    private function holdCurrency(RunReport $report, NormalisedProduct $product, array $held, bool $dryRun): void
    {
        if ($held === []) {
            return;
        }

        array_push($report->heldCurrency, ...$held);

        foreach ($held as $entry) {
            $report->tally('held_currency', $entry->currency);
        }

        $skus = implode(', ', array_slice(array_map(fn (HeldCurrency $entry): string => $entry->vendorSku, $held), 0, 10));
        $currencies = implode(', ', array_unique(array_map(fn (HeldCurrency $entry): string => $entry->currency, $held)));

        $report->message(sprintf(
            '%s %s [%s]: %d %s came back priced in %s, not GBP; the stored GBP cost, price, compare price and availability %s, nothing converted, no price removed (SKUs: %s%s). It is looked at again on the next run.',
            $report->vendorCode,
            $product->name,
            $product->vendorProductId,
            count($held),
            count($held) === 1 ? 'SKU' : 'SKUs',
            $currencies,
            $dryRun ? 'would be kept' : 'were kept',
            $skus,
            count($held) > 10 ? ', ...' : '',
        ));
    }

    /**
     * One report line per product, and every held variant in the full list.
     *
     * @param  array<string, HeldPrice>|list<HeldPrice>  $held
     */
    private function hold(RunReport $report, NormalisedProduct $product, array $held, bool $dryRun): void
    {
        if ($held === []) {
            return;
        }

        $held = array_values($held);
        array_push($report->held, ...$held);

        $threshold = rtrim(rtrim(number_format(PriceChangeGuard::threshold(), 2, '.', ''), '0'), '.');
        $skus = implode(', ', array_slice(array_map(fn (HeldPrice $price): string => $price->vendorSku, $held), 0, 10));
        $more = count($held) > 10 ? ', ...' : '';

        $report->message(sprintf(
            '%s %s [%s]: %d %s with a cost change of more than %s%%; cost, price and compare price %s (SKUs: %s%s). Accept with --accept-product=%s.',
            $report->vendorCode,
            $product->name,
            $product->vendorProductId,
            count($held),
            count($held) === 1 ? 'SKU' : 'SKUs',
            $threshold,
            $dryRun ? 'would be kept' : 'kept',
            $skus,
            $more,
            $product->vendorProductId,
        ));
    }

    /**
     * A product absent from two consecutive successful full runs is set to
     * draft and its variants to stock 0. Nothing is ever deleted.
     *
     * Compared by ID against `vendor_products`, read in chunks.
     *
     * @param  array<string, true>  $present
     */
    private function discontinueMissing(Vendor $vendor, array $present, ?CatalogueWriter $writer, RunReport $report): void
    {
        $limit = (int) config('vendorsync.discontinue_after_missed_runs', 2);

        VendorProduct::query()
            ->where('vendor_id', $vendor->id)
            ->select(['id', 'vendor_id', 'product_id', 'vendor_product_id', 'missed_runs', 'draft_reasons'])
            ->chunkById(500, function (Collection $links) use ($present, $writer, $report, $limit): void {
                foreach ($links as $link) {
                    if (isset($present[(string) $link->vendor_product_id])
                        || in_array(DraftReason::MISSING_FROM_FEED, $link->draft_reasons ?? [], true)) {
                        continue;
                    }

                    // One ID of a product line the vendor still lists under another ID:
                    // the product stays on sale. The writer already took the SKUs the
                    // line no longer lists off sale, so nothing is counted against it.
                    if ($this->siblingPresent($link, $present)) {
                        continue;
                    }

                    $missed = min(255, $link->missed_runs + 1);

                    if ($writer === null) {
                        if ($missed >= $limit) {
                            $report->drafted++;
                            $report->message("{$report->vendorCode} product {$link->vendor_product_id} would be drafted: absent from {$missed} consecutive runs.");
                        }

                        continue;
                    }

                    $link->update(['missed_runs' => $missed]);

                    if ($missed >= $limit && $writer->discontinue($link)) {
                        $report->drafted++;
                        $report->productIds[] = $link->product_id;
                        $report->message("{$report->vendorCode} product {$link->vendor_product_id} was absent from {$missed} consecutive runs: drafted, stock set to 0.");
                    }
                }
            });
    }

    /**
     * Whether another link of the same Lunar product is in the feed today.
     *
     * @param  array<string, true>  $present
     */
    private function siblingPresent(VendorProduct $link, array $present): bool
    {
        return VendorProduct::query()
            ->where('vendor_id', $link->vendor_id)
            ->where('product_id', $link->product_id)
            ->where('id', '!=', $link->id)
            ->pluck('vendor_product_id')
            ->contains(fn ($id): bool => isset($present[(string) $id]));
    }

    private function outOfScope(RunReport $report, string $reason): void
    {
        $report->outOfScope++;
        $report->tally('out_of_scope', $reason);
    }

    /**
     * Counts, distinct values and (for the first twenty) one sample line.
     * Nothing of the product itself is kept.
     *
     * @param  list<string>  $draftReasons
     */
    private function count(RunReport $report, NormalisedProduct $product, bool $created, string $status, array $draftReasons): void
    {
        $created ? $report->created++ : $report->updated++;

        if (array_diff($draftReasons, [DraftReason::NO_IMAGE]) !== []) {
            $report->drafted++;
        }

        foreach ($product->collections as $collection) {
            $report->tally('collection', $collection);
        }

        foreach ($draftReasons as $reason) {
            $report->tally('draft_reason', $reason);
        }

        foreach (array_unique(array_map(fn (NormalisedVariant $variant): string => $variant->taxClass, $product->variants)) as $taxClass) {
            $report->tally('tax_class', $taxClass);
        }

        $report->tally('brand', $product->brand ?? '(no brand)');

        if (count($report->samples) >= RunReport::SAMPLE_LIMIT || $product->variants === []) {
            return;
        }

        $prices = array_values(array_filter(array_map(fn (NormalisedVariant $variant): ?int => $variant->price, $product->variants), fn (?int $price): bool => $price !== null));
        $range = $prices === [] ? 'unpriced' : sprintf('%s to %s ex VAT', number_format(min($prices) / 100, 2), number_format(max($prices) / 100, 2));

        $report->sample(sprintf(
            '%s %s %s [%s]: %s, %s, %d variants, %s, %s%s',
            $created ? 'create' : 'update',
            $product->brand ?? '(no brand)',
            $product->name,
            $product->vendorProductId,
            $status.($draftReasons === [] ? '' : ' ('.implode(', ', $draftReasons).')'),
            $product->collections === [] ? 'no collection' : implode(', ', $product->collections),
            count($product->variants),
            $range,
            $product->variants[0]->taxClass,
            $product->safetyClass === null ? '' : ', '.$product->safetyClass,
        ));
    }

    /**
     * The run collected product IDs only. They are loaded and sent to the
     * search index in small chunks, after every database write has been
     * committed (writes run inside withoutSyncingToSearch()).
     *
     * A chunk that throws is reported and the next one is tried. After three
     * failed chunks in a row the rest are not attempted, because the search
     * engine is most likely down. Every product that was not indexed has its
     * payload hash cleared, otherwise the next run would see an unchanged
     * payload, skip the product and never index it. The run is marked failed
     * (and so alerts), with a message that says the database writes succeeded.
     */
    private function reindex(Vendor $vendor, RunReport $report): void
    {
        $ids = array_values(array_unique($report->productIds));
        $chunks = array_chunk($ids, max(1, (int) config('vendorsync.reindex_chunk', 100)));

        /** @var list<int> $indexed */
        $indexed = [];
        /** @var list<int> $failed */
        $failed = [];
        /** @var list<int> $skipped */
        $skipped = [];
        $consecutive = 0;

        foreach ($chunks as $position => $chunk) {
            if ($consecutive >= self::REINDEX_MAX_CONSECUTIVE_FAILURES) {
                $skipped = array_merge(...array_slice($chunks, $position));

                break;
            }

            try {
                $products = Product::query()->whereIn('id', $chunk)->get();

                Brand::query()->whereIn('id', $products->pluck('brand_id')->filter()->unique())->get()->searchable();
                $products->searchable();

                array_push($indexed, ...$chunk);
                $consecutive = 0;
            } catch (Throwable $exception) {
                report($exception);

                $consecutive++;
                array_push($failed, ...$chunk);

                $report->error(sprintf(
                    'Search indexing failed for %d products (Lunar product IDs %d to %d, chunk %d of %d): %s: %s',
                    count($chunk),
                    min($chunk),
                    max($chunk),
                    $position + 1,
                    count($chunks),
                    class_basename($exception),
                    $exception->getMessage(),
                ));
            }
        }

        $report->reindexedProductIds = $indexed;

        // Never "reindexed": the products were sent, and nothing here knows
        // that Meilisearch has applied them (with Scout queueing, not even
        // that they were sent yet).
        if ($indexed !== []) {
            $report->indexing = config('scout.queue')
                ? sprintf('%d products queued for indexing', count($indexed))
                : sprintf('%d products sent to the search index (applied asynchronously; run catalogue:verify-index)', count($indexed));
        }

        $unindexed = [...$failed, ...$skipped];

        if ($unindexed === []) {
            return;
        }

        $message = sprintf(
            'Search indexing failed: %d of %d written products are not in the search index (%d in failed chunks, %d not attempted after %d failed chunks in a row). All database writes succeeded; only indexing failed. Their payload hashes were cleared, so the next run rewrites and reindexes them.',
            count($unindexed),
            count($ids),
            count($failed),
            count($skipped),
            self::REINDEX_MAX_CONSECUTIVE_FAILURES,
        );

        try {
            foreach (array_chunk($unindexed, 500) as $chunk) {
                VendorProduct::query()->where('vendor_id', $vendor->id)->whereIn('product_id', $chunk)->update(['payload_hash' => null]);
            }
        } catch (Throwable $exception) {
            report($exception);

            $message .= ' The payload hashes could NOT be cleared ('.class_basename($exception).': '.$exception->getMessage().'): run this vendor again with --force.';
        }

        // A run that already failed or aborted keeps its status.
        if ($report->ok()) {
            $report->finish(RunReport::FAILED, $message);
        } else {
            $report->message($message);
        }
    }

    /**
     * A dry run leaves a full report on disk (a file, not a database
     * write). Credentials never appear in it.
     */
    private function saveReport(RunReport $report, string $kind = 'dry-run'): RunReport
    {
        $directory = (string) config('vendorsync.reports_path');
        File::ensureDirectoryExists($directory);

        $path = $directory.DIRECTORY_SEPARATOR.sprintf('%s-catalogue-%s-%s.json', strtolower($report->vendorCode), $kind, now()->format('Ymd-His'));

        File::put($path, json_encode($report->toArray(), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));

        $report->reportPath = $path;

        return $report;
    }
}
