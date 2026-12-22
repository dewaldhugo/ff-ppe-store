@php
    $heading = 'text-sm font-semibold uppercase tracking-wider text-white/75';
    $link = 'text-white/90 hover:text-white hover:underline';
    $phoneHref = \App\Support\Store::phoneHref();
    $emailHref = \App\Support\Store::emailHref();
@endphp

<footer class="surface-dark bg-brand-charcoal text-white">
    {{-- Two columns even on a phone: the logo and contact details across the top, then Products beside Customer service and Company beside Legal, so the footer is not one long list. Five columns from lg. --}}
    <x-ui.container class="grid grid-cols-2 gap-x-6 gap-y-8 py-8 sm:gap-10 sm:py-12 lg:grid-cols-5">
        <div class="col-span-2 space-y-2 text-sm sm:space-y-3 lg:col-span-1">
            <a href="{{ route('home') }}" class="inline-block" data-footer-logo>
                <x-storefront.logo light />
            </a>
            <address class="not-italic text-white/90">{{ \App\Support\Store::contactAddress() }}</address>
            <p>
                @if ($phoneHref)
                    <a href="{{ $phoneHref }}" class="{{ $link }}">{{ \App\Support\Store::phone() }}</a>
                @else
                    <span>{{ \App\Support\Store::phone() }}</span>
                @endif
            </p>
            <p>
                @if ($emailHref)
                    <a href="{{ $emailHref }}" class="{{ $link }}">{{ \App\Support\Store::email() }}</a>
                @else
                    <span>{{ \App\Support\Store::email() }}</span>
                @endif
            </p>
        </div>

        <nav aria-labelledby="footer-products">
            <h2 id="footer-products" class="{{ $heading }}">Products</h2>
            <ul class="mt-3 space-y-2 text-sm sm:mt-4" data-footer-categories>
                @foreach ($categories as $category)
                    <li><a href="{{ $category['url'] }}" class="{{ $link }}">{{ $category['name'] }}</a></li>
                @endforeach
            </ul>
            <ul class="mt-2 space-y-2 text-sm" data-footer-videos>
                <li><a href="{{ route('tiger-grip') }}" class="{{ $link }}">Tiger Grip</a></li>
                <li><a href="{{ route('videos') }}" class="{{ $link }}">Videos</a></li>
            </ul>
        </nav>

        <nav aria-labelledby="footer-service">
            <h2 id="footer-service" class="{{ $heading }}">Customer service</h2>
            <ul class="mt-3 space-y-2 text-sm sm:mt-4">
                <li><a href="{{ route('contact') }}" class="{{ $link }}">Contact</a></li>
                <li><a href="{{ route('size-guide') }}" class="{{ $link }}">Size Guide</a></li>
                <li><a href="{{ route('technical-features') }}" class="{{ $link }}">Technical Features</a></li>
                <li><a href="{{ route('wear-trials') }}" class="{{ $link }}">Wear Trials</a></li>
                <li><a href="{{ route('delivery') }}" class="{{ $link }}">Delivery Information</a></li>
                <li><a href="{{ route('returns') }}" class="{{ $link }}">Returns and Refunds</a></li>
            </ul>
        </nav>

        {{-- The fourth column is the newsletter sign-up alone (it keeps the address for now; nothing is sent). --}}
        <livewire:newsletter.sign-up />

        {{-- The fifth: Company (About) above Legal, so the two short lists share a column. --}}
        <div class="space-y-6 sm:space-y-8">
            <nav aria-labelledby="footer-company">
                <h2 id="footer-company" class="{{ $heading }}">Company</h2>
                <ul class="mt-3 space-y-2 text-sm sm:mt-4">
                    <li><a href="{{ route('about') }}" class="{{ $link }}">About</a></li>
                    <li><a href="{{ route('careers') }}" class="{{ $link }}">Careers &amp; Partnerships</a></li>
                </ul>
            </nav>

            <nav aria-labelledby="footer-legal">
                <h2 id="footer-legal" class="{{ $heading }}">Legal</h2>
                <ul class="mt-3 space-y-2 text-sm sm:mt-4">
                    <li><a href="{{ route('terms') }}" class="{{ $link }}">Terms and Conditions</a></li>
                    <li><a href="{{ route('privacy') }}" class="{{ $link }}">Privacy Policy</a></li>
                    <li><a href="{{ route('cookies') }}" class="{{ $link }}">Cookie Policy</a></li>
                    <li><a href="{{ route('accessibility') }}" class="{{ $link }}">Accessibility Statement</a></li>
                </ul>
            </nav>
        </div>
    </x-ui.container>

    <div class="border-t border-white/20">
        <x-ui.container class="flex flex-col gap-4 py-6 text-sm text-white/90 sm:flex-row sm:items-center sm:justify-between">
            <div class="space-y-2">
                {{-- Fixed wording from the client: it names the company and a year, and does not follow the .env or the date. --}}
                <p data-copyright>Copyright &copy; Frontline Holdings Ltd. 2021. All rights reserved.</p>
                <p data-company-number>Company Registration Number: 13184904.</p>
            </div>

            {{-- The ways to pay, as small badges (public/images/payments/badge-*.svg: Stripe, Visa, Mastercard, American Express). Each is a whole 60 x 38 card, so it needs no styling of its own. --}}
            <ul class="flex flex-wrap items-center gap-2.5" aria-label="Accepted payment methods" data-footer-payments>
                @foreach (['stripe' => 'Stripe', 'visa' => 'Visa', 'mastercard' => 'Mastercard', 'amex' => 'American Express'] as $badge => $label)
                    <li><img src="{{ asset('images/payments/badge-'.$badge.'.svg') }}" alt="{{ $label }}" title="{{ $label }}" width="54" height="34" loading="lazy" class="h-[34px] w-[54px]" data-payment-badge="{{ $badge }}"></li>
                @endforeach
            </ul>
        </x-ui.container>
    </div>
</footer>
