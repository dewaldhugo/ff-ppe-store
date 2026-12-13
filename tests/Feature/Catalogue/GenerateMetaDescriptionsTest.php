<?php

declare(strict_types=1);

use App\Domain\Catalogue\Seo\MetaDescriptionGenerator;
use App\Domain\VendorSync\Models\VendorFieldLock;
use Lunar\FieldTypes\ListField;
use Lunar\FieldTypes\Text;
use Lunar\FieldTypes\TranslatedText;
use Lunar\Models\Product;
use Tests\Support\CatalogueFactory;

/** @param  list<string>  $points */
function productWithKeyPoints(string $name, array $points, ?string $short = null): Product
{
    $product = CatalogueFactory::product($name, [['colour' => 'Black', 'size' => '8', 'stock' => 5]]);
    $data = ['key_points' => new ListField($points)];

    if ($short !== null) {
        $data['short_description'] = new TranslatedText(['en' => new Text($short)]);
    }

    $product->update(['attribute_data' => $product->attribute_data->merge($data)]);

    return $product->refresh();
}

it('builds a meta description from the brand, the name and the key points', function (): void {
    $product = productWithKeyPoints('ID Armband', ['Tough clear PVC.', 'Adjustable elastic band', 'Kit includes:']);

    expect(app(MetaDescriptionGenerator::class)->generate($product))
        ->toBe('Test Brand ID Armband: Tough clear PVC; Adjustable elastic band.');
});

it('keeps a meta description within the limit, at a word boundary', function (): void {
    $product = productWithKeyPoints('Boot', array_fill(0, 12, 'Reinforced toe cap for extra protection'));

    $description = app(MetaDescriptionGenerator::class)->generate($product);

    expect(mb_strlen($description))->toBeLessThanOrEqual(MetaDescriptionGenerator::LIMIT)
        ->and($description)->toEndWith('…');
});

it('returns null for a product with no key points', function (): void {
    expect(app(MetaDescriptionGenerator::class)->generate(productWithKeyPoints('Plain', [])))->toBeNull();
});

it('writes and locks a short description for products that have none, and leaves existing ones alone', function (): void {
    $without = productWithKeyPoints('Armband', ['Wipe cleanable']);
    $with = productWithKeyPoints('Gloves', ['Heavyweight'], 'Written by hand.');

    $this->artisan('catalogue:generate-meta-descriptions')->assertSuccessful();

    expect($without->refresh()->translateAttribute('short_description'))->toBe('Test Brand Armband: Wipe cleanable.')
        ->and($with->refresh()->translateAttribute('short_description'))->toBe('Written by hand.')
        ->and(VendorFieldLock::where('product_id', $without->id)->where('field', 'short_description')->exists())->toBeTrue()
        ->and(VendorFieldLock::where('product_id', $with->id)->exists())->toBeFalse();
});

it('saves nothing on a dry run', function (): void {
    $product = productWithKeyPoints('Armband', ['Wipe cleanable']);

    $this->artisan('catalogue:generate-meta-descriptions --dry-run')->assertSuccessful();

    expect((string) $product->refresh()->translateAttribute('short_description'))->toBe('')
        ->and(VendorFieldLock::count())->toBe(0);
});
