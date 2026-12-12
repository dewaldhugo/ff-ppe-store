{{--
    UK/EU cookie consent notice (PECR and UK/EU GDPR): shown until the visitor has made a choice
    (App\Support\CookieConsent::decided()), with Accept and Reject given equal weight, as the ICO
    requires. The strictly necessary cookies (session, XSRF-TOKEN, remember me) never need consent
    and are not covered here. resources/js/cookie-consent.js handles both buttons and the
    "Manage cookie preferences" control on the Cookie Policy page.
--}}
@unless (\App\Support\CookieConsent::decided())
<div class="surface-dark fixed inset-x-0 bottom-0 z-40 border-t-2 border-white bg-brand-charcoal text-white shadow-lg print:hidden" data-cookie-banner role="region" aria-label="Cookie notice">
    <x-ui.container class="flex flex-col items-start gap-4 py-6 sm:flex-row sm:items-center sm:justify-between">
        <p class="text-sm text-white/90">
            We use essential cookies to make this site work. With your consent, we may also use analytics cookies to understand how you use the site and improve your experience. You can accept all cookies or reject non-essential ones. See our <a href="{{ route('cookies') }}" class="font-semibold text-white underline">Cookie Policy</a> for more information.
        </p>
        <div class="flex shrink-0 flex-wrap gap-3">
            <x-ui.button-outline type="button" :onDark="true" data-cookie-reject>Reject non-essential</x-ui.button-outline>
            <x-ui.button type="button" variant="accent" data-cookie-accept>Accept all</x-ui.button>
        </div>
    </x-ui.container>
</div>
@endunless
