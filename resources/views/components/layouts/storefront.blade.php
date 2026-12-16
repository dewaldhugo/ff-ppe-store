<!DOCTYPE html>
<html lang="en-GB" class="no-js">
<head>
    <x-storefront.gtm-head />

    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">

    {{-- Menus need JavaScript. This tells the stylesheet whether it is there. --}}
    <script>document.documentElement.classList.remove('no-js')</script>

    {{-- fullTitle is used as it stands (the home page); otherwise "Page | Store name". --}}
    @php
        $metaTitle = isset($fullTitle) ? $fullTitle : (isset($title) ? $title.' | '.\App\Support\Store::name() : \App\Support\Store::name());
        $isNoindex = config('store.noindex') || ! empty($noindex);
    @endphp
    <title>{{ $metaTitle }}</title>

    @isset($description)
        <meta name="description" content="{{ $description }}">
    @endisset

    @isset($canonical)
        <link rel="canonical" href="{{ $canonical }}">
    @endisset

    {{-- The site is out of search engines while STORE_NOINDEX is true. A page can also stay
         out once the site is live by passing noindex (the sign-in and account pages do). --}}
    @if ($isNoindex)
        <meta name="robots" content="noindex">
    @endif

    {{-- Open Graph and Twitter Card tags, for link previews (Slack, LinkedIn, X and the like). Left out on a
         noindex page (account, cart, checkout, auth): nothing there is meant to be shared. A product page passes
         its own ogImage (its first picture) and ogType="product"; every other page uses the store logo. --}}
    @unless ($isNoindex)
        <meta property="og:site_name" content="{{ \App\Support\Store::name() }}">
        <meta property="og:type" content="{{ $ogType ?? 'website' }}">
        <meta property="og:title" content="{{ $metaTitle }}">
        @isset($description)
            <meta property="og:description" content="{{ $description }}">
        @endisset
        <meta property="og:url" content="{{ $canonical ?? url()->current() }}">
        <meta property="og:image" content="{{ $ogImage ?? asset('images/og-default.png') }}">
        <meta property="og:image:width" content="1200">
        <meta property="og:image:height" content="630">
        <meta name="twitter:card" content="summary_large_image">
        <meta name="twitter:title" content="{{ $metaTitle }}">
        @isset($description)
            <meta name="twitter:description" content="{{ $description }}">
        @endisset
        <meta name="twitter:image" content="{{ $ogImage ?? asset('images/og-default.png') }}">
    @endunless

    <x-storefront.favicons />

    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @livewireStyles

    {{ $head ?? '' }}
</head>
<body class="flex min-h-screen flex-col bg-white text-ink antialiased">
    <x-storefront.gtm-noscript />

    <a href="#main" class="sr-only focus:not-sr-only focus:absolute focus:left-4 focus:top-4 focus:z-50 focus:rounded focus:bg-white focus:px-4 focus:py-2 focus:shadow">
        Skip to main content
    </a>

    <x-storefront.cookie-banner />

    <x-storefront.header />

    {{-- One-off message after an action, such as registering. --}}
    @if (session('status'))
        <div class="border-b border-border bg-surface-muted">
            <x-ui.container class="py-3">
                <x-ui.alert data-flash>{{ session('status') }}</x-ui.alert>
            </x-ui.container>
        </div>
    @endif

    @if (! empty($full))
        {{-- overflow-x-clip here too: the home page's full width bands (the Recently viewed band is w-screen, 100vw, scrollbar included) must not add a sideways scrollbar. --}}
        <main id="main" class="flex-1 overflow-x-clip">
            {{ $slot }}
        </main>
    @else
        {{-- overflow-x-clip: a full width band (100vw) must not add a sideways scrollbar. --}}
        <main id="main" class="flex-1 overflow-x-clip">
            <x-ui.container class="py-8">
                {{ $slot }}
            </x-ui.container>
        </main>
    @endif

    <x-storefront.footer />

    <x-storefront.compare-bar />

    <x-storefront.back-to-top />

    @livewireScripts
</body>
</html>
