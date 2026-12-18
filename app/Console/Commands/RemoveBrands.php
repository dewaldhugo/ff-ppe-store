<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Catalogue\Brands\BrandRemover;
use Illuminate\Console\Command;
use Throwable;

/**
 * Removes brands and every product they own for good (BrandRemover). Always run it with --dry-run first, on the server as well as
 * locally; nothing can be undone afterwards except from a database backup.
 */
final class RemoveBrands extends Command
{
    protected $signature = 'catalogue:remove-brands
        {brands* : Brand names, matched in full and without regard to case (quote names with spaces)}
        {--dry-run : Show what would be removed and change nothing}
        {--force : Do not ask for confirmation}';

    protected $description = 'Delete brands with all their products, pictures, search entries and import records (dry run first)';

    public function handle(BrandRemover $remover): int
    {
        $plan = $remover->plan($this->argument('brands'));

        foreach ($plan['missing'] as $name) {
            $this->warn("No brand named \"{$name}\".");
        }

        if ($plan['brands'] === []) {
            $this->error('Nothing to remove.');

            return self::FAILURE;
        }

        $this->table(['Brand', 'Products', 'Published', 'Variants'], array_map(
            fn (array $brand): array => [$brand['name'], $brand['products'], $brand['published'], $brand['variants']],
            $plan['brands'],
        ));

        $this->line('Also removed with them:');

        foreach ($plan['counts'] as $label => $count) {
            $this->line(sprintf('  %-20s %d', str_replace('_', ' ', $label), $count));
        }

        if ($plan['order_lines'] > 0) {
            $this->error("{$plan['order_lines']} order line(s) point at these products. Orders are kept as history, so these brands cannot be removed.");

            return self::FAILURE;
        }

        if ($this->option('dry-run')) {
            $this->info('Dry run: nothing was changed.');

            return self::SUCCESS;
        }

        if (! $this->option('force') && ! $this->confirm('Delete all of this for good? This cannot be undone.')) {
            $this->line('Cancelled.');

            return self::FAILURE;
        }

        try {
            $remover->remove($plan);
        } catch (Throwable $e) {
            $this->error('Not removed: '.$e->getMessage());

            return self::FAILURE;
        }

        $this->info(count($plan['product_ids']).' products and '.count($plan['brands']).' brands removed.');
        $this->line('Add the names to `excluded_brands` of the vendor in config/vendorsync.php, or the next import brings them back. Add the brand slug and its product prefix (the slug and a hyphen) to `gone` in config/seo.php so its old addresses answer 410. Then run `php artisan catalogue:refresh-menu`, `php artisan optimize:clear` and `php artisan catalogue:verify-index`.');

        return self::SUCCESS;
    }
}
