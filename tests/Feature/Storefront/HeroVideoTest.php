<?php

declare(strict_types=1);

use App\Domain\Catalogue\Home\HeroClips;
use Illuminate\Support\Facades\Storage;

// The home hero's background video (<x-video-hero>, resources/js/video-hero.js): the clips are the .mp4 files in
// storage/app/public/hero, and with none the photo slideshow stays.

/** The home hero section. */
function videoHeroSection(string $html): string
{
    preg_match('#<section[^>]*data-home-hero.*?</section>\s*(?=<section[^>]*data-home-trust|<div class="bg-surface-muted|<div class="py-12|$)#s', $html, $section);

    return $section[0] ?? '';
}

beforeEach(function (): void {
    Storage::fake('public');
});

it('has no clips and no poster while the hero folder is empty', function (): void {
    expect(app(HeroClips::class)->get())->toBe(['clips' => [], 'poster' => null]);
});

it('takes every mp4 in the hero folder and keeps the file name order for files()', function (): void {
    Storage::disk('public')->put('hero/10-yard.mp4', 'x');
    Storage::disk('public')->put('hero/02-site.mp4', 'x');
    Storage::disk('public')->put('hero/01-gate.MP4', 'x');
    Storage::disk('public')->put('hero/notes.txt', 'x');
    Storage::disk('public')->put('hero/poster.webp', 'x');

    $urls = [
        Storage::disk('public')->url('hero/01-gate.MP4'),
        Storage::disk('public')->url('hero/02-site.mp4'),
        Storage::disk('public')->url('hero/10-yard.mp4'),
    ];

    expect(app(HeroClips::class)->files())->toBe(['hero/01-gate.MP4', 'hero/02-site.mp4', 'hero/10-yard.mp4'])
        ->and(collect(app(HeroClips::class)->get()['clips'])->sort()->values()->all())->toBe($urls);
});

it('shuffles the clips on every load: every order turns up', function (): void {
    foreach (['a', 'b', 'c', 'd'] as $name) {
        Storage::disk('public')->put('hero/'.$name.'.mp4', 'x');
    }

    $orders = [];

    for ($i = 0; $i < 200; $i++) {
        $orders[implode(',', app(HeroClips::class)->get()['clips'])] = true;
    }

    $firsts = collect(array_keys($orders))->map(fn (string $order): string => explode(',', $order)[0])->unique();

    // Four clips have 24 orders; 200 draws find far more than one, and every clip leads at some point.
    expect(count($orders))->toBeGreaterThan(8)->and($firsts)->toHaveCount(4);
});

it('uses the poster that matches the first clip, or the shared poster', function (): void {
    Storage::disk('public')->put('hero/only.mp4', 'x');
    Storage::disk('public')->put('hero/poster.webp', 'x');

    expect(app(HeroClips::class)->get()['poster'])->toBe(Storage::disk('public')->url('hero/poster.webp'));

    Storage::disk('public')->put('hero/only.jpg', 'x');

    expect(app(HeroClips::class)->get()['poster'])->toBe(Storage::disk('public')->url('hero/only.jpg'));
});

it('keeps the photo slideshow and the buttons while there are no clips', function (): void {
    $hero = videoHeroSection($this->get(route('home'))->assertOk()->getContent());

    expect($hero)->toContain('data-hero-slides')->toContain('data-hero-scrim')->toContain('data-hero-cta')
        ->and($hero)->not->toContain('data-video-hero');
});

it('plays the clips in the hero with the mosaic layers and the black overlay, and no photos', function (): void {
    Storage::disk('public')->put('hero/01-site.mp4', 'x');
    Storage::disk('public')->put('hero/02-yard.mp4', 'x');
    Storage::disk('public')->put('hero/poster.avif', 'x');

    $html = $this->get(route('home'))->assertOk()->getContent();
    $hero = videoHeroSection($html);

    preg_match('#data-clips="([^"]*)"#', $hero, $clips);
    preg_match_all('#<video[^>]*data-hero-video[^>]*>#', $hero, $videos);

    expect(collect(json_decode(html_entity_decode($clips[1] ?? '[]'), true))->sort()->values()->all())->toBe([
        Storage::disk('public')->url('hero/01-site.mp4'),
        Storage::disk('public')->url('hero/02-yard.mp4'),
    ])
        ->and($hero)->toContain('data-video-hero')->toContain('data-poster="'.Storage::disk('public')->url('hero/poster.avif').'"')
        ->and($videos[0])->toHaveCount(2)
        ->and($videos[0][0])->toContain('is-front')->toContain('muted')->toContain('playsinline')->toContain('poster="')
        ->and($videos[0][1])->not->toContain('is-front')
        ->and($hero)->toContain('data-hero-mosaic')->toContain('video-hero__overlay')
        ->and($hero)->not->toContain('data-hero-slides')->not->toContain('data-hero-scrim');
});

it('keeps the heading, the sub-heading and the buttons over the video, with the trust strip below it', function (): void {
    Storage::disk('public')->put('hero/01-site.mp4', 'x');

    $html = $this->get(route('home'))->assertOk()->getContent();
    $hero = videoHeroSection($html);

    expect($hero)->toContain('data-hero-heading')->toContain('data-hero-cta')->not->toContain('data-home-trust')
        ->and($html)->toContain('data-home-trust')
        // A guest also gets the trade account button.
        ->and($hero)->toContain('Open a trade account')
        ->and(substr_count($html, '<h1'))->toBe(1);
});

it('puts the video code in the stylesheet and the script, with the fixed settings', function (): void {
    $css = (string) file_get_contents(resource_path('css/video-hero.css'));
    $js = (string) file_get_contents(resource_path('js/video-hero.js'));
    $entry = (string) file_get_contents(resource_path('js/app.js'));

    expect($css)->toContain('linear-gradient(to top right, rgba(0, 0, 0, 0.69), rgba(0, 0, 0, 0.1725))')
        ->and($css)->toContain('.video-hero__overlay')->toContain('z-index: 4')
        ->and((string) file_get_contents(resource_path('css/app.css')))->toContain("@import './video-hero.css';")
        ->and($js)->toContain('cols: 24')->toContain('rows: 14')->toContain('stagger: 2000')->toContain('tileFade: 450')->toContain('jitter: 0.2')->toContain("pattern: 'diagBL'")
        ->and($entry)->toContain('import { initVideoHeroes } from "./video-hero"')->toContain('DOMContentLoaded')
        // The store has neither Livewire navigate nor Turbo, so no listener for them.
        ->and($entry)->not->toContain('livewire:navigated')->not->toContain('turbo:');
});
