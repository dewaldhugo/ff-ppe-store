<?php

declare(strict_types=1);

namespace App\Domain\Catalogue\Media;

use Spatie\MediaLibrary\Conversions\Events\ConversionHasBeenCompletedEvent;
use SplFixedArray;
use SplQueue;

/**
 * Removes a vendor photo's own backdrop from the "og" conversion once Spatie has generated it, so
 * a share image is pure white right up to the product's edge instead of showing the photo's own
 * grey or off-white studio background as a seam against the white padding ProductMediaDefinitions
 * adds. Flood fills inward from the canvas border, which the padding already guarantees is pure
 * white, keeping only pixels within TOLERANCE of pure white itself. Each candidate is judged
 * against that one fixed reference, never against its neighbour: a neighbour-to-neighbour chain
 * would let the fill walk, one small step at a time, across a blurred or anti-aliased edge and
 * then through the whole of a solid-coloured product, since identical neighbours always pass.
 */
final class RemoveOgBackground
{
    /** Distance from pure white (0-441, the diagonal of the 0-255 cube) still treated as backdrop. */
    private const int TOLERANCE = 60;

    public function __invoke(ConversionHasBeenCompletedEvent $event): void
    {
        if ($event->conversion->getName() !== 'og') {
            return;
        }

        $path = $event->media->getPath('og');

        if (! file_exists($path)) {
            return;
        }

        $contents = file_get_contents($path);

        if ($contents === false) {
            return;
        }

        $image = @imagecreatefromstring($contents);

        if ($image === false) {
            return;
        }

        self::floodFillToWhite($image);

        imagewebp($image, $path);
    }

    /** @var int Not yet looked at. */
    private const int UNCHECKED = 0;

    /** @var int Confirmed backdrop, already painted white. */
    private const int BACKGROUND = 1;

    /** @var int Checked and kept: too far from white to be the backdrop. */
    private const int REJECTED = 2;

    /**
     * @param  \GdImage  $image
     */
    private static function floodFillToWhite($image): void
    {
        $width = imagesx($image);
        $height = imagesy($image);
        $white = imagecolorallocate($image, 255, 255, 255);

        $state = new SplFixedArray($width * $height);
        $queue = new SplQueue;

        for ($x = 0; $x < $width; $x++) {
            self::accept($x, 0, $width, $white, $image, $state, $queue);
            self::accept($x, $height - 1, $width, $white, $image, $state, $queue);
        }

        for ($y = 0; $y < $height; $y++) {
            self::accept(0, $y, $width, $white, $image, $state, $queue);
            self::accept($width - 1, $y, $width, $white, $image, $state, $queue);
        }

        $neighbours = [[-1, -1], [0, -1], [1, -1], [-1, 0], [1, 0], [-1, 1], [0, 1], [1, 1]];

        while (! $queue->isEmpty()) {
            $index = $queue->dequeue();
            $x = $index % $width;
            $y = intdiv($index, $width);

            foreach ($neighbours as [$dx, $dy]) {
                $nx = $x + $dx;
                $ny = $y + $dy;

                if ($nx < 0 || $nx >= $width || $ny < 0 || $ny >= $height) {
                    continue;
                }

                if ($state[$ny * $width + $nx] !== self::UNCHECKED) {
                    continue;
                }

                self::accept($nx, $ny, $width, $white, $image, $state, $queue);
            }
        }
    }

    /**
     * @param  \GdImage  $image
     */
    private static function accept(int $x, int $y, int $width, int $white, $image, SplFixedArray $state, SplQueue $queue): void
    {
        $index = $y * $width + $x;
        $colour = imagecolorsforindex($image, imagecolorat($image, $x, $y));

        $distance = ($colour['red'] - 255) ** 2 + ($colour['green'] - 255) ** 2 + ($colour['blue'] - 255) ** 2;

        if ($distance > self::TOLERANCE ** 2) {
            $state[$index] = self::REJECTED;

            return;
        }

        $state[$index] = self::BACKGROUND;
        imagesetpixel($image, $x, $y, $white);
        $queue->enqueue($index);
    }
}
