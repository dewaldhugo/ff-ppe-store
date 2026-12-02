@props([
    'clips' => [],          // array of video URLs, played in order, looping
    'poster' => null,       // first-frame image (AVIF/WebP); also the reduced-motion fallback
    'nextClipUrl' => null,  // optional JSON endpoint returning { "url": "..." }
])

<section
    {{ $attributes->merge(['class' => 'video-hero']) }}
    data-video-hero
    data-clips="{{ json_encode(array_values($clips)) }}"
    @if ($nextClipUrl) data-next-clip-url="{{ $nextClipUrl }}" @endif
    @if ($poster) data-poster="{{ $poster }}" @endif
>
    <video class="video-hero__vid is-front" data-hero-video muted playsinline preload="auto" loop
           aria-hidden="true" @if ($poster) poster="{{ $poster }}" @endif></video>
    <video class="video-hero__vid" data-hero-video muted playsinline preload="auto" loop aria-hidden="true"></video>
    <canvas class="video-hero__mosaic" data-hero-mosaic hidden aria-hidden="true"></canvas>
    <div class="video-hero__overlay" aria-hidden="true"></div>
</section>
