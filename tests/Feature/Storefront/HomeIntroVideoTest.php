<?php

declare(strict_types=1);

use App\Models\HomeIntro;

// The home intro is two columns: the admin's heading and text on the left, a fixed promo video (and key points)
// on the right. The words stay editable in the admin; the video and key points are fixed in the view.

function introColumns(object $test): string
{
    $html = $test->get(route('home'))->assertOk()->getContent();
    preg_match('#<div[^>]*data-home-intro[ >].*?data-industries-heading#s', $html, $block);

    return $block[0] ?? '';
}

it('lays the intro out as copy on the left and the video on the right, with the video first on a phone', function (): void {
    $html = $this->get(route('home'))->assertOk()->getContent();

    preg_match('#<div[^>]*data-home-intro(?:\s[^>]*)?>#', $html, $grid);
    preg_match('#<div[^>]*data-home-intro-copy[^>]*>#', $html, $copy);
    preg_match('#<div[^>]*data-home-intro-video[^>]*>#', $html, $video);

    expect($grid[0] ?? '')->toContain('md:grid-cols-2')->toContain('items-center')
        ->and($copy[0] ?? '')->toContain('order-2')->toContain('md:order-1')
        ->and($video[0] ?? '')->toContain('order-1')->toContain('md:order-2')->toContain('aspect-video')
        ->and(strpos($html, 'data-home-intro-copy'))->toBeLessThan((int) strpos($html, 'data-home-intro-video'));
});

it('keeps the heading and text from the admin settings in the left column', function (): void {
    expect(introColumns($this))->toContain('Workplace Protection Simplified')->toContain('data-industries-intro');

    HomeIntro::query()->create(['heading' => 'Our new heading', 'body' => "First paragraph.\n\nSecond one."]);

    $block = introColumns($this);

    expect($block)->toContain('Our new heading')->not->toContain('Workplace Protection Simplified')
        ->and($block)->toContain('<p>First paragraph.</p>')->toContain('<p>Second one.</p>');
});

it('shows the three key points and no scorecard button', function (): void {
    $block = introColumns($this);

    expect($block)->toContain('One supplier for 4,400+ PPE products')
        ->and($block)->toContain('Orders, tracking and invoices in your own dashboard')
        ->and($block)->toContain('Free product trials and a personal account manager')
        ->and(substr_count($block, 'text-brand-teal'))->toBeGreaterThanOrEqual(3)
        ->and($block)->not->toContain('data-home-intro-scorecard')->not->toContain('scorecard.frontlinesafetygear.com');
});

it('has a native player that does not autoplay, loop or mute, and fetches nothing until played', function (): void {
    $html = $this->get(route('home'))->assertOk()->getContent();

    preg_match('#<video[^>]*>#s', $html, $tag);
    $video = $tag[0] ?? '';

    expect($video)->toContain(' controls')->toContain('playsinline')->toContain('preload="none"')
        ->and($video)->toContain('poster="'.asset('video/frontline-difference-poster-v1.jpg').'"')
        ->and($video)->not->toContain('autoplay')->not->toContain('loop')->not->toContain('muted')
        ->and($html)->toContain('<source src="'.asset('video/frontline-difference-v2.mp4').'" type="video/mp4">')
        ->and($html)->toContain('aria-label="Play the Frontline Safety Gear overview video"')
        ->and($html)->toContain('x-on:play="playing = true"')
        ->and($html)->toContain('x-on:ended="playing = false"');
});

it('describes the video to search engines with VideoObject JSON-LD on absolute addresses', function (): void {
    $html = $this->get(route('home'))->assertOk()->getContent();

    preg_match_all('#<script type="application/ld\+json">(.*?)</script>#s', $html, $scripts);
    $video = collect($scripts[1])->map(fn (string $json): array => json_decode($json, true))->firstWhere('@type', 'VideoObject');
    $site = rtrim((string) config('app.url'), '/');

    expect($video)->toBeArray()
        ->and($video['name'])->toBe('The Frontline Difference')
        ->and($video['description'])->toBe('An 80-second overview of how Frontline Safety Gear simplifies PPE procurement for UK and EU businesses.')
        ->and($video['thumbnailUrl'])->toBe($site.'/video/frontline-difference-poster-v1.jpg')
        ->and($video['contentUrl'])->toBe($site.'/video/frontline-difference-v2.mp4')
        ->and($video['uploadDate'])->toBe('2026-12-23')
        ->and($video['duration'])->toBe('PT1M21S');
});

it('has the video and poster files in public/video', function (): void {
    expect(public_path('video/frontline-difference-v2.mp4'))->toBeFile()
        ->and(public_path('video/frontline-difference-poster-v1.jpg'))->toBeFile()
        ->and(getimagesize(public_path('video/frontline-difference-poster-v1.jpg'))[0])->toBe(1920);
});
