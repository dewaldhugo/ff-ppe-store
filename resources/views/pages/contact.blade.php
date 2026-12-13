{{--
    Contact page, in the storefront layout.
    Route: /contact (route name contact), see routes/web.php.

    Copy is supplied by the client. The enquiry form is the Livewire component
    App\Livewire\Contact\EnquiryForm; it emails the same people as a new order
    (STORE_ORDER_NOTIFICATION_EMAILS), or the store email / STORE_ENQUIRY_EMAIL while none are set. Left out on purpose: the hero photo and
    the sister-site buttons. The address and phone number are in the footer and the phone is under the email here.
--}}
@php
    $emailHref = \App\Support\Store::emailHref();
    $phoneHref = \App\Support\Store::phoneHref();
@endphp

<x-layouts.storefront title="Contact Our Safety Specialists" description="Need a bulk quote, compliance documents or help choosing the right gear? Contact our safety specialists for fast, expert advice." :canonical="route('contact')">
    <x-ui.section-heading title="Contact us" tag="h1" />

    <div class="mt-10 grid gap-10 md:grid-cols-2 md:gap-16">
        <section aria-labelledby="enquire-now">
            <h2 id="enquire-now" class="text-2xl text-brand-navy sm:text-3xl">Enquire Now</h2>
            <p class="mt-2 font-semibold text-brand-blue" data-contact-tagline>Safety Starts With the Right Gear. Talk to Our Specialists.</p>

            <p class="mt-6 leading-relaxed text-ink" data-contact-intro>Whether you need a bulk quote, compliance documentation, or help choosing the right gear for your site, our safety specialists are ready to assist.</p>

            <p class="mt-6 flex items-center gap-3 text-xl font-semibold" data-contact-email>
                <svg aria-hidden="true" class="h-6 w-6 shrink-0 text-brand-navy" fill="none" stroke="currentColor" stroke-width="1.75" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M21.75 6.75v10.5a2.25 2.25 0 0 1-2.25 2.25h-15a2.25 2.25 0 0 1-2.25-2.25V6.75m19.5 0A2.25 2.25 0 0 0 19.5 4.5h-15a2.25 2.25 0 0 0-2.25 2.25m19.5 0v.243a2.25 2.25 0 0 1-1.07 1.916l-7.5 4.615a2.25 2.25 0 0 1-2.36 0L3.32 8.91a2.25 2.25 0 0 1-1.07-1.916V6.75"/></svg>
                @if ($emailHref)
                    <a href="{{ $emailHref }}" class="text-brand-blue hover:underline">{{ \App\Support\Store::email() }}</a>
                @else
                    <span class="text-brand-blue">{{ \App\Support\Store::email() }}</span>
                @endif
            </p>

            <p class="mt-6 flex items-center gap-3 text-xl font-semibold" data-contact-phone>
                <svg aria-hidden="true" class="h-6 w-6 shrink-0 text-brand-navy" fill="none" stroke="currentColor" stroke-width="1.75" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M2.25 6.75c0 8.284 6.716 15 15 15h2.25a2.25 2.25 0 0 0 2.25-2.25v-1.372c0-.516-.351-.966-.852-1.091l-4.423-1.106c-.44-.11-.902.055-1.173.417l-.97 1.293c-.282.376-.769.542-1.21.38a12.035 12.035 0 0 1-7.143-7.143c-.162-.441.004-.928.38-1.21l1.293-.97c.363-.271.527-.734.417-1.173L6.963 3.102a1.125 1.125 0 0 0-1.091-.852H4.5A2.25 2.25 0 0 0 2.25 4.5v2.25Z"/></svg>
                @if ($phoneHref)
                    <a href="{{ $phoneHref }}" class="text-brand-blue hover:underline">{{ \App\Support\Store::phone() }}</a>
                @else
                    <span class="text-brand-blue">{{ \App\Support\Store::phone() }}</span>
                @endif
            </p>

            <address class="mt-6 not-italic leading-relaxed text-ink" data-contact-address>{{ \App\Support\Store::contactAddress() }}</address>
        </section>

        <livewire:contact.enquiry-form />
    </div>
</x-layouts.storefront>
