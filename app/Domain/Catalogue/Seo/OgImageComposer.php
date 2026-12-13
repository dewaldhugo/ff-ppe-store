<?php

declare(strict_types=1);

namespace App\Domain\Catalogue\Seo;

use Illuminate\Support\Facades\Storage;
use Lunar\Models\Product;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

/**
 * The link-preview picture of a product: its first image, contained on a white 1200 x 630 canvas with 5% padding on every
 * side, saved as a JPEG in its own folder on the public disk (og/{product id}.jpg). It only reads the product's existing
 * conversion files and never changes a media record or an image, so deleting the folder undoes everything.
 */
final class OgImageComposer
{
    public const int WIDTH = 1200;

    public const int HEIGHT = 630;

    private const float PADDING = 0.05;

    private const string DISK = 'public';

    public function path(Product $product): string
    {
        return 'og/'.$product->id.'.jpg';
    }

    public function exists(Product $product): bool
    {
        return Storage::disk(self::DISK)->exists($this->path($product));
    }

    public function urlFor(Product $product): ?string
    {
        return $this->exists($product) ? Storage::disk(self::DISK)->url($this->path($product)) : null;
    }

    public function firstImage(Product $product): ?Media
    {
        return $product->getFirstMedia(config('lunar.media.collection'));
    }

    /**
     * @return ?string The path written, or null when the product has no usable image.
     */
    public function compose(Product $product): ?string
    {
        $media = $this->firstImage($product);

        if ($media === null) {
            return null;
        }

        $source = $this->sourceFile($media);

        if ($source === null) {
            return null;
        }

        $image = $this->load($source);

        if ($image === null) {
            return null;
        }

        $width = imagesx($image);
        $height = imagesy($image);
        $boxWidth = (int) round(self::WIDTH * (1 - 2 * self::PADDING));
        $boxHeight = (int) round(self::HEIGHT * (1 - 2 * self::PADDING));
        $scale = min($boxWidth / $width, $boxHeight / $height);
        $targetWidth = max(1, (int) round($width * $scale));
        $targetHeight = max(1, (int) round($height * $scale));

        $canvas = imagecreatetruecolor(self::WIDTH, self::HEIGHT);
        imagefill($canvas, 0, 0, (int) imagecolorallocate($canvas, 255, 255, 255));
        imagecopyresampled(
            $canvas,
            $image,
            intdiv(self::WIDTH - $targetWidth, 2),
            intdiv(self::HEIGHT - $targetHeight, 2),
            0,
            0,
            $targetWidth,
            $targetHeight,
            $width,
            $height,
        );

        ob_start();
        imagejpeg($canvas, null, 85);
        $jpeg = (string) ob_get_clean();

        Storage::disk(self::DISK)->put($this->path($product), $jpeg);

        return $this->path($product);
    }

    private function sourceFile(Media $media): ?string
    {
        foreach (['large', 'medium', ''] as $conversion) {
            $file = $media->getPath($conversion);

            if (is_file($file)) {
                return $file;
            }
        }

        return null;
    }

    private function load(string $file): ?\GdImage
    {
        $contents = file_get_contents($file);
        $image = $contents === false ? false : @imagecreatefromstring($contents);

        return $image === false ? null : $image;
    }
}
