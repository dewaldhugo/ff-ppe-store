<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Catalogue\Seo\MetaDescriptionGenerator;
use App\Domain\VendorSync\Models\VendorFieldLock;
use App\Support\PlainText;
use Illuminate\Console\Command;
use Lunar\FieldTypes\Text;
use Lunar\FieldTypes\TranslatedText;
use Lunar\Models\Product;

/**
 * Fills the short description (the product page's meta description) of every product that has none, from its key points.
 * A product that already has one is never touched, and each description written is locked so a later import does not
 * overwrite it. Products with no key points are listed, for copy by hand.
 */
final class GenerateMetaDescriptions extends Command
{
    protected $signature = 'catalogue:generate-meta-descriptions
        {--brand= : Only products of the brand with this name}
        {--dry-run : List what would be written without saving anything}';

    protected $description = 'Write a short description (meta description) from the key points of products that have none';

    public function handle(MetaDescriptionGenerator $generator): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $brand = $this->option('brand');
        $written = 0;
        $noKeyPoints = [];

        Product::query()
            ->with('brand')
            ->when(is_string($brand) && $brand !== '', fn ($query) => $query->whereHas('brand', fn ($q) => $q->where('name', $brand)))
            ->orderBy('id')
            ->each(function (Product $product) use ($generator, $dryRun, &$written, &$noKeyPoints): void {
                if (PlainText::from($product->translateAttribute('short_description')) !== '') {
                    return;
                }

                $description = $generator->generate($product);

                if ($description === null) {
                    $noKeyPoints[] = $product->id.' '.$product->translateAttribute('name');

                    return;
                }

                $this->line($product->id.' | '.$description);

                if (! $dryRun) {
                    $product->update([
                        'attribute_data' => $product->attribute_data->merge([
                            'short_description' => new TranslatedText(['en' => new Text($description)]),
                        ]),
                    ]);

                    VendorFieldLock::firstOrCreate(['product_id' => $product->id, 'field' => 'short_description']);
                }

                $written++;
            });

        $this->info(($dryRun ? 'Would write ' : 'Wrote ')."{$written} short descriptions.");

        if ($noKeyPoints !== []) {
            $this->warn(count($noKeyPoints).' products have no short description and no key points, so need copy by hand:');

            foreach ($noKeyPoints as $line) {
                $this->line('  '.$line);
            }
        }

        return self::SUCCESS;
    }
}
