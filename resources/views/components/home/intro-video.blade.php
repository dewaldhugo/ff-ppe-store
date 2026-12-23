{{--
    The promo video beside the home intro text: a native player (controls, no autoplay, no loop, not muted, nothing fetched
    until played) with a play button over the poster. The button needs Alpine and stays hidden without it, when the
    native controls are all there is. The 16:9 box is reserved by `aspect-video`, so nothing shifts while the poster loads.
    The files are versioned (-v1, -v2); a new cut gets a new name. The poster keeps its own version. The VideoObject JSON-LD uses absolute addresses on APP_URL.
--}}
@php
    $videoPath = 'video/frontline-difference-v2.mp4';
    $posterPath = 'video/frontline-difference-poster-v1.jpg';
    $siteUrl = rtrim((string) config('app.url'), '/');
    $videoLd = [
        '@context' => 'https://schema.org',
        '@type' => 'VideoObject',
        'name' => 'The Frontline Difference',
        'description' => 'An 80-second overview of how Frontline Safety Gear simplifies PPE procurement for UK and EU businesses.',
        'thumbnailUrl' => $siteUrl.'/'.$posterPath,
        'contentUrl' => $siteUrl.'/'.$videoPath,
        'uploadDate' => '2026-12-23',
        'duration' => 'PT1M21S',
    ];
@endphp

<script type="application/ld+json">{!! json_encode($videoLd, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) !!}</script>

<div {{ $attributes->class('relative aspect-video overflow-hidden rounded-lg bg-brand-navy shadow-lg') }} x-data="{ playing: false }" data-home-intro-video>
    <video
        x-ref="video"
        class="block h-full w-full object-cover"
        controls
        playsinline
        preload="none"
        width="1920"
        height="1080"
        poster="{{ asset($posterPath) }}"
        aria-label="The Frontline Difference: an 80-second overview of Frontline Safety Gear"
        x-on:play="playing = true"
        x-on:ended="playing = false"
    >
        <source src="{{ asset($videoPath) }}" type="video/mp4">
        Your browser cannot play this video.
    </video>

    <button
        type="button"
        class="group absolute inset-0 flex items-center justify-center bg-black/10 transition-colors hover:bg-black/20 focus-visible:outline-2 focus-visible:-outline-offset-4 focus-visible:outline-white"
        aria-label="Play the Frontline Safety Gear overview video"
        x-cloak
        x-show="! playing"
        x-on:click="playing = true; $refs.video.play().catch(() => { playing = false })"
        data-home-intro-video-play
    >
        <span class="flex size-20 items-center justify-center rounded-full bg-[#00776E] shadow-lg transition-transform duration-200 group-hover:scale-110 group-focus-visible:scale-110">
            <svg class="ml-1 size-9 text-white" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M8 5.14v13.72a1 1 0 0 0 1.52.85l11.43-6.86a1 1 0 0 0 0-1.7L9.52 4.29A1 1 0 0 0 8 5.14Z"/></svg>
        </span>
    </button>
</div>
