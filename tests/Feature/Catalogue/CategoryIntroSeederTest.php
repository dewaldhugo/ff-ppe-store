<?php

declare(strict_types=1);

use App\Domain\Catalogue\Keys\CatalogueKeys;
use App\Support\PlainText;
use Database\Seeders\CategoryIntroSeeder;
use Lunar\FieldTypes\Text;
use Lunar\FieldTypes\TranslatedText;

// db:seed --class=CategoryIntroSeeder does what catalogue:seed-category-intros does, and keeps staff text.

function introText(string $handle): string
{
    $description = CatalogueKeys::collection($handle)->refresh()->attribute_data->get('description');

    return PlainText::from($description instanceof TranslatedText ? $description->getValue()->get('en')?->getValue() : null);
}

it('fills empty category descriptions from the drafts and leaves staff text alone', function (): void {
    $collection = CatalogueKeys::collection('safety-shoes');
    $collection->update(['attribute_data' => $collection->attribute_data->merge([
        'description' => new TranslatedText(['en' => new Text('<p>Written by staff.</p>')]),
    ])]);

    $this->artisan('db:seed', ['--class' => CategoryIntroSeeder::class, '--force' => true])->assertSuccessful();

    expect(introText('safety-boots'))->toStartWith('Safety boots for work in the UK')
        ->and(introText('safety-shoes'))->toBe('Written by staff.');

    // Running it again changes nothing.
    $this->artisan('db:seed', ['--class' => CategoryIntroSeeder::class, '--force' => true])->assertSuccessful();

    expect(introText('safety-boots'))->toStartWith('Safety boots for work in the UK');
});
