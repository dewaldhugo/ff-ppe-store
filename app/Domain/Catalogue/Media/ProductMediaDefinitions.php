<?php

declare(strict_types=1);

namespace App\Domain\Catalogue\Media;

use Lunar\Base\MediaDefinitionsInterface;
use Spatie\Image\Enums\AlignPosition;
use Spatie\Image\Enums\Fit;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

/**
 * Product images as the data contract defines them: collection "images" on
 * the "products" disk, with WebP conversions thumb (300), medium (800) and
 * large (1200, the widest an image is stored). "small" is kept because Lunar's admin panel requests it.
 * "og" is for sharing, not the data contract: the storefront pads product photos with a backdrop in CSS
 * (.card-backdrop, .card-picture) that a raw image embed cannot use. Vendor photos vary in aspect (some
 * square, some wide), so "og" fits the photo inside a 5% margin of the 1200x630 social preview size, then
 * pads whichever side falls short (top and bottom for a wide photo, left and right for a square one)
 * rather than cropping, so the whole subject always stays visible with room to breathe. The pad is forced
 * white, regardless of the vendor photo's own backdrop, for a consistent look across every product.
 */
final class ProductMediaDefinitions implements MediaDefinitionsInterface
{
    public const string DISK = 'products';

    /** The product's documents (data contract, Media): English product sheets, one per colour. No conversions. */
    public const string DOCUMENTS = 'documents';

    /** The product's own videos, uploaded in the admin (MP4 or WebM): shown on the product page under the vendor's video. No conversions. */
    public const string VIDEOS = 'videos';

    /** @var array<string, int> */
    private const array CONVERSIONS = [
        'thumb' => 300,
        'medium' => 800,
        'large' => 1200,
    ];

    public function registerMediaConversions(HasMedia $model, ?Media $media = null): void
    {
        // A document (a product sheet PDF) or a video is stored as it is, never converted.
        if ($media !== null && in_array($media->collection_name, [self::DOCUMENTS, self::VIDEOS], true)) {
            return;
        }

        $model->addMediaConversion('small')
            ->fit(Fit::Contain, 300, 300)
            ->format('webp')
            ->nonQueued();
    }

    public function registerMediaCollections(HasMedia $model): void
    {
        // Reset to avoid registering the collection twice.
        $model->mediaCollections = [];

        $collection = $model
            ->addMediaCollection(config('lunar.media.collection'))
            ->useDisk(self::DISK);

        if ($fallbackUrl = config('lunar.media.fallback.url')) {
            $collection->useFallbackUrl($fallbackUrl);
        }

        if ($fallbackPath = config('lunar.media.fallback.path')) {
            $collection->useFallbackPath($fallbackPath);
        }

        $model->addMediaCollection(self::DOCUMENTS)->useDisk(self::DISK);
        $model->addMediaCollection(self::VIDEOS)->useDisk(self::DISK);

        $collection->registerMediaConversions(function () use ($model): void {
            foreach (self::CONVERSIONS as $name => $size) {
                $model->addMediaConversion($name)
                    ->fit(Fit::Max, $size, $size)
                    ->format('webp');
            }

            $model->addMediaConversion('og')
                ->fit(Fit::Contain, 1080, 567)
                ->resizeCanvas(1200, 630, AlignPosition::Center, false, '#FFFFFF')
                ->format('webp');
        });
    }

    /**
     * @return array<string, string>
     */
    public function getMediaCollectionTitles(): array
    {
        return ['images' => 'Images', self::DOCUMENTS => 'Documents', self::VIDEOS => 'Videos'];
    }

    /**
     * @return array<string, string>
     */
    public function getMediaCollectionDescriptions(): array
    {
        return ['images' => ''];
    }
}
