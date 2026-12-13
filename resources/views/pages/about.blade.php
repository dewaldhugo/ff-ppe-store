{{--
    About page, in the storefront layout.
    Route: /about (route name about), see routes/web.php.

    Plain text only: the heading and the text under it. Both are edited in the admin (Website Content, About page) and read through
    App\Domain\Content\AboutContent, which falls back to the standard words (the client's copy) while nothing has been saved. The text
    is Markdown, turned into HTML with raw HTML stripped and unsafe links refused, and styled here with the selectors on the wrapper.
--}}
@php
    $about = app(\App\Domain\Content\AboutContent::class)->get();
@endphp

<x-layouts.storefront title="About Our Trade PPE Supplier" description="Frontline has supplied safety footwear since 2020 and now provides head-to-toe protection to UK and EU businesses: footwear, workwear, PPE and accessories." :canonical="route('about')">
    @if (\App\Domain\Content\AboutContent::isHtml($about['body']))
        {{-- A text written as HTML is the whole page, so it brings its own heading and layout. --}}
        <article class="w-full" data-about>
            <div data-about-copy>{!! \App\Domain\Content\AboutContent::html($about['body']) !!}</div>
        </article>
    @else
        <article class="w-full" data-about>
            <x-ui.section-heading :title="$about['heading']" tag="h1" />

            <div
                class="mt-6 max-w-4xl leading-relaxed text-ink [&_a]:font-semibold [&_a]:text-brand-blue [&_a]:underline [&_h2]:mt-10 [&_h2]:text-2xl [&_h2]:text-brand-navy sm:[&_h2]:text-3xl [&_h2:first-child]:mt-0 [&_h3]:mt-6 [&_h3]:text-xl [&_h3]:text-brand-navy [&_li]:mt-2 [&_ol]:mt-4 [&_ol]:list-decimal [&_ol]:pl-6 [&_p]:mt-4 [&_h2+p]:mt-4 [&_ul]:mt-4 [&_ul]:list-disc [&_ul]:pl-6"
                data-about-copy
            >{!! \App\Domain\Content\AboutContent::html($about['body']) !!}</div>
        </article>
    @endif
</x-layouts.storefront>
