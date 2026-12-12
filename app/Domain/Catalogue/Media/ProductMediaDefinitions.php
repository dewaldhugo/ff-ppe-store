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
 * rather than cropping, so the whole subject always stays visible with room to breathe. The pad colour is
 * sampled from the photo's own corners, so it blends into whatever backdrop the vendor shot it against
 * instead of showing a seam against a fixed colour.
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

        $collection->registerMediaConversions(function (Media $media) use ($model): void {
            foreach (self::CONVERSIONS as $name => $size) {
                $model->addMediaConversion($name)
                    ->fit(Fit::Max, $size, $size)
                    ->format('webp');
            }

            $model->addMediaConversion('og')
                ->fit(Fit::Contain, 1080, 567)
                ->resizeCanvas(1200, 630, AlignPosition::Center, false, self::backgroundColour($media))
                ->format('webp');
        });
    }

    /**
     * The photo's own background colour, so the "og" canvas pad blends in rather than showing a seam.
     * Averages the four corner pixels, since a single corner can land on an antialiased edge or a fleck
     * of noise. A corner with any transparency is skipped: GD's stored RGB for a transparent pixel is
     * meaningless (often zeroed to black), not the colour the photo would show against a white page.
     * Falls back to white if the file cannot be read, or every corner is transparent.
     */
    private static function backgroundColour(Media $media): string
    {
        try {
            $image = imagecreatefromstring(file_get_contents($media->getPath()));

            if ($image === false) {
                return '#FFFFFF';
            }

            $width = imagesx($image);
            $height = imagesy($image);

            $corners = [[0, 0], [$width - 1, 0], [0, $height - 1], [$width - 1, $height - 1]];

            [$red, $green, $blue, $opaqueCorners] = [0, 0, 0, 0];

            foreach ($corners as [$x, $y]) {
                $rgb = imagecolorsforindex($image, imagecolorat($image, $x, $y));

                if ($rgb['alpha'] > 0) {
                    continue;
                }

                $red += $rgb['red'];
                $green += $rgb['green'];
                $blue += $rgb['blue'];
                $opaqueCorners++;
            }

            if ($opaqueCorners === 0) {
                return '#FFFFFF';
            }

            return sprintf('#%02X%02X%02X', intdiv($red, $opaqueCorners), intdiv($green, $opaqueCorners), intdiv($blue, $opaqueCorners));
        } catch (\Throwable) {
            return '#FFFFFF';
        }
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
