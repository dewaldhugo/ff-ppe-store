<?php

declare(strict_types=1);

namespace App\Domain\Catalogue\Home;

use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * The background clips of the home hero (<x-video-hero>), read from the `hero` folder of the public disk
 * (storage/app/public/hero, served at /storage/hero). Nothing is listed anywhere: every `.mp4` in the folder
 * is a clip.
 *
 * The order is random on every page load (the first clip is the one a visitor sees first, then the rest follow
 * in the shuffled order and loop). The poster, the still shown before the video plays and the reduced motion
 * fallback, is the image with the same name as the first clip (01-site.mp4 has 01-site.avif, .webp, .jpg, .jpeg
 * or .png), so it always matches the clip about to play; if that clip has none, the image called `poster` is used.
 *
 * Video files are never committed (storage/app/public is git-ignored): copy them to the server. Encode them first:
 *
 *   ffmpeg -i input.mp4 -vf "scale=1920:-2:flags=lanczos" -an -c:v libx264 -preset slow -crf 24 -pix_fmt yuv420p -profile:v high -movflags +faststart 01-site.mp4
 *   ffmpeg -i 01-site.mp4 -frames:v 1 -vf "scale=1920:-2" -q:v 3 01-site.jpg
 *
 * No audio, +faststart, progressive MP4 (not HLS), and at least 8 seconds each. With no clip in the folder the home
 * hero keeps its photo slideshow.
 */
final class HeroClips
{
    public const string DIRECTORY = 'hero';

    private const array POSTERS = ['avif', 'webp', 'jpg', 'jpeg', 'png'];

    /**
     * The clips in file name order, whatever the visitor sees.
     *
     * @return list<string> Paths on the public disk.
     */
    public function files(): array
    {
        try {
            $files = Storage::disk('public')->files(self::DIRECTORY);
        } catch (Throwable $e) {
            report($e);

            return [];
        }

        $clips = array_values(array_filter($files, fn (string $file): bool => strtolower(pathinfo($file, PATHINFO_EXTENSION)) === 'mp4'));
        usort($clips, fn (string $a, string $b): int => strnatcasecmp($a, $b));

        return $clips;
    }

    /**
     * The clips in a random order, with the poster of the first one.
     *
     * @return array{clips: list<string>, poster: ?string}
     */
    public function get(): array
    {
        $clips = $this->files();

        if ($clips === []) {
            return ['clips' => [], 'poster' => null];
        }

        shuffle($clips);

        $disk = Storage::disk('public');

        return [
            'clips' => array_map(fn (string $file): string => $disk->url($file), $clips),
            'poster' => $this->poster($clips[0]),
        ];
    }

    /** The poster of a clip: an image with its name, or the shared `poster` image. */
    private function poster(string $clip): ?string
    {
        $disk = Storage::disk('public');

        foreach ([pathinfo($clip, PATHINFO_FILENAME), 'poster'] as $name) {
            foreach (self::POSTERS as $extension) {
                $path = self::DIRECTORY.'/'.$name.'.'.$extension;

                if ($disk->exists($path)) {
                    return $disk->url($path);
                }
            }
        }

        return null;
    }
}
