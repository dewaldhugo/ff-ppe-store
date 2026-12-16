<?php

declare(strict_types=1);

namespace App\Domain\VendorSync;

use App\Domain\VendorSync\Beeswift\BeeswiftMapper;
use App\Domain\VendorSync\Beeswift\BeeswiftSource;
use App\Domain\VendorSync\Blackrock\BlackrockMapper;
use App\Domain\VendorSync\Blackrock\BlackrockPageFetcher;
use App\Domain\VendorSync\Blackrock\BlackrockRodoFetcher;
use App\Domain\VendorSync\Blackrock\BlackrockSource;
use App\Domain\VendorSync\Blackrock\BlackrockStockFeed;
use App\Domain\VendorSync\Console\BlackrockPagesCommand;
use App\Domain\VendorSync\Console\BlackrockRodoCommand;
use App\Domain\VendorSync\Console\CatalogueCommand;
use App\Domain\VendorSync\Console\ImagesCommand;
use App\Domain\VendorSync\Console\MergeSplitsCommand;
use App\Domain\VendorSync\Console\PictogramsCommand;
use App\Domain\VendorSync\Console\PortwestPagesCommand;
use App\Domain\VendorSync\Console\ProductSheetsCommand;
use App\Domain\VendorSync\Console\RepriceCommand;
use App\Domain\VendorSync\Console\StatusCommand;
use App\Domain\VendorSync\Console\StockCommand;
use App\Domain\VendorSync\Footsure\FootsureMapper;
use App\Domain\VendorSync\Footsure\FootsureSource;
use App\Domain\VendorSync\Images\ImageDownloader;
use App\Domain\VendorSync\Normalisers\Features;
use App\Domain\VendorSync\Normalisers\PricingRules;
use App\Domain\VendorSync\Normalisers\VendorMarkups;
use App\Domain\VendorSync\Portwest\PortwestMapper;
use App\Domain\VendorSync\Portwest\PortwestPageFetcher;
use App\Domain\VendorSync\Portwest\PortwestSource;
use App\Domain\VendorSync\SafetyJogger\ApiClient;
use App\Domain\VendorSync\SafetyJogger\ProductFetcher;
use App\Domain\VendorSync\SafetyJogger\SafetyJoggerMapper;
use App\Domain\VendorSync\SafetyJogger\SafetyJoggerSource;
use App\Domain\VendorSync\SafetyJogger\SafetyJoggerStockFeed;
use App\Domain\VendorSync\Stanley\StanleyMapper;
use App\Domain\VendorSync\Stanley\StanleySource;
use App\Domain\VendorSync\Support\RequestTimer;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Http\Client\Factory as Http;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\ServiceProvider;

/**
 * Wires the ingestion module: one source and one mapper per vendor code,
 * the artisan commands and the schedule.
 *
 * Adding a vendor means binding `vendorsync.source.{CODE}` and
 * `vendorsync.mapper.{CODE}` here. The writer is not touched.
 */
final class VendorSyncServiceProvider extends ServiceProvider
{
    private const string TIMEZONE = 'Europe/London';

    public function register(): void
    {
        // One timer per process: the client records, the run reads.
        $this->app->singleton(RequestTimer::class);

        // The markups set in the admin, read once per run or request.
        $this->app->singleton(VendorMarkups::class);

        $this->app->bind(Features::class, fn (): Features => new Features(config('vendorsync.features')));

        $this->app->bind(ApiClient::class, fn (Application $app): ApiClient => new ApiClient(
            $app->make(Http::class),
            $app->make('cache.store'),
            config('vendorsync.safety_jogger'),
            $app->make(RequestTimer::class),
        ));

        $this->app->bind(ImageDownloader::class, fn (Application $app): ImageDownloader => new ImageDownloader(
            $app->make(Http::class),
            $app->make('cache.store'),
            config('vendorsync.images'),
        ));

        // Safety Jogger
        $this->app->bind('vendorsync.source.SJ', function (Application $app): SafetyJoggerSource {
            // One client for the list, the details and the re-fetches, so its
            // throttle sees every request.
            $client = $app->make(ApiClient::class);
            $config = config('vendorsync.safety_jogger');

            return new SafetyJoggerSource(
                $client,
                $config,
                new ProductFetcher($client, $config, $app->make(RequestTimer::class)),
            );
        });
        $this->app->bind('vendorsync.mapper.SJ', fn (Application $app): SafetyJoggerMapper => new SafetyJoggerMapper(
            config('vendorsync.safety_jogger'),
            config('vendorsync.size_charts.SJ'),
            $app->make(Features::class),
            PricingRules::calculator('SJ'),
        ));
        $this->app->bind('vendorsync.stock.SJ', fn (Application $app): SafetyJoggerStockFeed => new SafetyJoggerStockFeed(
            $app->make(ApiClient::class),
        ));

        // Footsure
        $this->app->bind('vendorsync.source.FS', fn (Application $app): FootsureSource => new FootsureSource(
            config('vendorsync.footsure'),
            // Product lines listed under several ProductIDs are found with it and imported as one.
            mapper: $app->make('vendorsync.mapper.FS'),
        ));
        $this->app->bind('vendorsync.mapper.FS', fn (Application $app): FootsureMapper => new FootsureMapper(
            config('vendorsync.footsure'),
            $app->make(Features::class),
            PricingRules::calculator('FS'),
        ));

        // Beeswift. The source reads the two files from a local folder; how they get there is not decided yet.
        $this->app->bind('vendorsync.source.BS', fn (): BeeswiftSource => new BeeswiftSource(config('vendorsync.beeswift')));
        $this->app->bind('vendorsync.mapper.BS', fn (Application $app): BeeswiftMapper => new BeeswiftMapper(
            config('vendorsync.beeswift'),
            $app->make(Features::class),
            PricingRules::calculator('BS'),
        ));

        // Blackrock. The source reads the two files from a local folder.
        $this->app->bind('vendorsync.source.BR', fn (): BlackrockSource => new BlackrockSource(config('vendorsync.blackrock')));
        $this->app->bind('vendorsync.stock.BR', fn (): BlackrockStockFeed => new BlackrockStockFeed(
            config('vendorsync.blackrock'),
            fn (): array => DB::table('vendor_offers')
                ->join('vendors', 'vendors.id', '=', 'vendor_offers.vendor_id')
                ->where('vendors.code', 'BR')
                ->pluck('vendor_offers.vendor_sku')
                ->map(strval(...))
                ->all(),
        ));
        $this->app->bind(BlackrockPageFetcher::class, fn (Application $app): BlackrockPageFetcher => new BlackrockPageFetcher($app->make(Http::class), config('vendorsync.blackrock')));
        $this->app->bind(BlackrockRodoFetcher::class, fn (Application $app): BlackrockRodoFetcher => new BlackrockRodoFetcher($app->make(Http::class), config('vendorsync.blackrock')));
        $this->app->bind('vendorsync.mapper.BR', fn (Application $app): BlackrockMapper => new BlackrockMapper(config('vendorsync.blackrock'), $app->make(Features::class), PricingRules::calculator('BR')));

        // Stanley. One workbook, read once for a one-off import; the source reads it from a local folder like Beeswift's.
        $this->app->bind('vendorsync.source.ST', fn (): StanleySource => new StanleySource(config('vendorsync.stanley')));
        $this->app->bind('vendorsync.mapper.ST', fn (Application $app): StanleyMapper => new StanleyMapper(
            config('vendorsync.stanley'),
            $app->make(Features::class),
            PricingRules::calculator('ST'),
        ));

        // Portwest. No data file: the client's table lives in config and the portwest.com pages are saved by
        // `vendorsync:portwest-pages` for the source to read.
        $this->app->bind('vendorsync.source.PW', fn (): PortwestSource => new PortwestSource(config('vendorsync.portwest')));
        $this->app->bind(PortwestPageFetcher::class, fn (Application $app): PortwestPageFetcher => new PortwestPageFetcher($app->make(Http::class), config('vendorsync.portwest')));
        $this->app->bind('vendorsync.mapper.PW', fn (Application $app): PortwestMapper => new PortwestMapper(
            config('vendorsync.portwest'),
            $app->make(Features::class),
            PricingRules::calculator('PW'),
            config('vendorsync.size_charts.PW'),
        ));
    }

    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->commands([
                BlackrockPagesCommand::class,
                BlackrockRodoCommand::class,
                CatalogueCommand::class,
                StockCommand::class,
                ImagesCommand::class,
                MergeSplitsCommand::class,
                PictogramsCommand::class,
                PortwestPagesCommand::class,
                ProductSheetsCommand::class,
                RepriceCommand::class,
                StatusCommand::class,
            ]);
        }

        $this->callAfterResolving(Schedule::class, function (Schedule $schedule): void {
            $this->schedule($schedule);
        });
    }

    /**
     * Only registers when VENDORSYNC_SCHEDULE_ENABLED=true, so a developer
     * machine never polls the production API on its own. Each catalogue
     * command queues its image jobs when it finishes.
     */
    private function schedule(Schedule $schedule): void
    {
        if (! config('vendorsync.schedule_enabled')) {
            return;
        }

        $schedule->command('vendorsync:catalogue SJ')
            ->dailyAt('02:15')->timezone(self::TIMEZONE)->withoutOverlapping()->onOneServer();

        $schedule->command('vendorsync:stock SJ')
            ->everyFifteenMinutes()->timezone(self::TIMEZONE)->withoutOverlapping()->onOneServer();

        // The Footsure export is created around 06:05.
        $schedule->command('vendorsync:catalogue FS')
            ->dailyAt('07:20')->timezone(self::TIMEZONE)->withoutOverlapping()->onOneServer();

        // Weekly full image refresh.
        $schedule->command('vendorsync:images SJ --refresh')
            ->weeklyOn(0, '03:30')->timezone(self::TIMEZONE)->withoutOverlapping()->onOneServer();

        $schedule->command('vendorsync:images FS --refresh')
            ->weeklyOn(0, '08:30')->timezone(self::TIMEZONE)->withoutOverlapping()->onOneServer();
    }
}
