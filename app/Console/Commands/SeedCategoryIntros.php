<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Catalogue\Keys\CatalogueKeys;
use App\Support\PlainText;
use Illuminate\Console\Command;
use Lunar\FieldTypes\Text;
use Lunar\FieldTypes\TranslatedText;
use Lunar\Models\Attribute;
use Lunar\Models\Collection;

/**
 * Fills the Description of each category with the draft intro text in `config/category_intros.php`, and turns that
 * field into a rich text editor in the admin (Catalogue, Collections) so staff can write paragraphs. A category that
 * already has text is left alone, so anything staff wrote is never overwritten, unless --force. Safe to run again.
 */
final class SeedCategoryIntros extends Command
{
    protected $signature = 'catalogue:seed-category-intros
        {--dry-run : List what would be written without saving anything}
        {--force : Replace text that is already there}';

    protected $description = 'Write the draft category intro texts into the empty Description of each category';

    public function handle(): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $force = (bool) $this->option('force');
        $written = 0;
        $kept = 0;

        if (! $dryRun) {
            $this->prepareField();
        }

        foreach ((array) config('category_intros', []) as $handle => $text) {
            try {
                $collection = CatalogueKeys::collection((string) $handle);
            } catch (\Throwable) {
                $this->components->warn("No category with the handle [{$handle}]: skipped.");

                continue;
            }

            if (! $force && $this->hasIntro($collection)) {
                $kept++;

                continue;
            }

            $this->line(($dryRun ? 'Would write ' : 'Writing ').$handle);

            if (! $dryRun) {
                $collection->update([
                    'attribute_data' => $collection->attribute_data->merge([
                        'description' => new TranslatedText(['en' => new Text($this->html((string) $text))]),
                    ]),
                ]);
            }

            $written++;
        }

        $this->components->info(($dryRun ? 'Would write ' : 'Wrote ')."{$written} intro texts, left {$kept} that already had text.");

        return self::SUCCESS;
    }

    private function hasIntro(Collection $collection): bool
    {
        $description = $collection->attribute_data->get('description');

        return PlainText::from($description instanceof TranslatedText ? $description->getValue()->get('en')?->getValue() : null) !== '';
    }

    /** The draft paragraphs as HTML, which is what the rich text editor stores. */
    private function html(string $text): string
    {
        $paragraphs = preg_split('/\R{2,}/', trim($text)) ?: [];

        return implode('', array_map(fn (string $paragraph): string => '<p>'.e(trim($paragraph)).'</p>', $paragraphs));
    }

    /** The collection Description becomes a rich text field with a helper line, so staff can edit paragraphs. */
    private function prepareField(): void
    {
        Attribute::query()
            ->where('attribute_type', Collection::morphName())
            ->where('handle', 'description')
            ->get()
            ->each(function (Attribute $attribute): void {
                $attribute->update([
                    'configuration' => collect($attribute->configuration)->merge(['richtext' => true]),
                    'description' => ['en' => 'Shown under the heading of the first page of the category on the website (not on filtered or later pages). Write for buyers, and say what the category holds.'],
                ]);
            });
    }
}
