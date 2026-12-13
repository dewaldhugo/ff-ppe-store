<?php

declare(strict_types=1);

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

/**
 * One-off cleanup after the reverted og-image and product-seo-meta work: drops the product_seo_meta table and its
 * migrations row, deletes every `*-og.*` conversion file, and removes the `og` entry from each media row. Run it once per
 * environment (--dry-run first), then delete this command.
 */
final class CleanupOgImageRemnants extends Command
{
    private const string TABLE = 'product_seo_meta';

    private const string MIGRATION = '2026_12_11_120000_create_product_seo_meta_table';

    protected $signature = 'catalogue:cleanup-og-remnants {--dry-run : Report what would be removed without changing anything}';

    protected $description = 'Remove the leftovers of the reverted og-image and product SEO meta work (one-off)';

    public function handle(): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $prefix = $dryRun ? 'Would remove' : 'Removed';

        if (Schema::hasTable(self::TABLE)) {
            $rows = DB::table(self::TABLE)->count();

            if (! $dryRun) {
                Schema::drop(self::TABLE);
            }

            $this->line("{$prefix} table ".self::TABLE." ({$rows} rows).");
        } else {
            $this->line('Table '.self::TABLE.' is already gone.');
        }

        $migrationRows = DB::table('migrations')->where('migration', self::MIGRATION)->count();

        if ($migrationRows > 0 && ! $dryRun) {
            DB::table('migrations')->where('migration', self::MIGRATION)->delete();
        }

        $this->line("{$prefix} {$migrationRows} migrations row.");

        $files = 0;
        $mediaRows = 0;

        Media::query()
            ->where('generated_conversions', 'like', '%"og"%')
            ->chunkById(500, function ($chunk) use ($dryRun, &$files, &$mediaRows): void {
                foreach ($chunk as $media) {
                    $original = $media->getPath();
                    $stem = pathinfo($original, PATHINFO_FILENAME);

                    foreach (glob(dirname($original).'/conversions/'.$stem.'-og.*') ?: [] as $file) {
                        $files++;

                        if (! $dryRun) {
                            unlink($file);
                        }
                    }

                    $mediaRows++;

                    if (! $dryRun) {
                        $conversions = $media->generated_conversions;
                        unset($conversions['og']);
                        $media->generated_conversions = $conversions;
                        $media->saveQuietly();
                    }
                }
            });

        $this->line("{$prefix} {$files} og files and the og entry on {$mediaRows} media rows.");

        return self::SUCCESS;
    }
}
