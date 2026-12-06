<x-layouts.account title="Register" heading="Register for a Frontline Trade Account">
    <div class="space-y-4 text-ink-muted" data-register-intro>
        <p>Register for free and simplify your workplace safety procurement. Access business pricing, real-time stock availability, free wear trials and dedicated account management.</p>
    </div>

    {{-- Only what a trade account needs to start. The company address and VAT number are left for the customer's account (My Account) and for staff in the admin. --}}
    <form method="POST" action="{{ route('register') }}" novalidate class="mt-8 grid gap-4 sm:grid-cols-2" data-register-form>
        @csrf

        <x-ui.field name="first_name" label="First name" placeholder="First name" autocomplete="given-name" maxlength="100" />
        <x-ui.field name="last_name" label="Last name" placeholder="Last name" autocomplete="family-name" maxlength="100" />
        <x-ui.field name="company_name" label="Company name" placeholder="Company name" autocomplete="organization" maxlength="150" class="sm:col-span-2" />
        <x-ui.field name="email" label="Business email" type="email" placeholder="name@company.co.uk" autocomplete="email" maxlength="255" class="sm:col-span-2" />
        <x-ui.select name="industry" label="Industry" :options="\App\Domain\Accounts\Industries::all()" placeholder="Select your industry" class="sm:col-span-2" />
        <x-ui.field name="phone" label="Telephone" type="tel" placeholder="Business telephone" :optional="true" autocomplete="tel" maxlength="20" class="sm:col-span-2" />
        <x-ui.field name="password" label="Password" type="password" placeholder="Create your password" autocomplete="new-password" maxlength="255" hint="At least 10 characters, with letters and numbers." class="sm:col-span-2" />

        <x-storefront.honeypot />

        <p class="text-sm text-ink-muted sm:col-span-2" data-register-terms>
            By registering, you agree to our
            <a href="{{ route('terms') }}" class="font-semibold text-brand-blue underline">Terms &amp; Conditions</a>
            and acknowledge our
            <a href="{{ route('privacy') }}" class="font-semibold text-brand-blue underline">Privacy Policy</a>.
        </p>

        <div class="sm:col-span-2">
            <x-ui.button type="submit" class="w-full">Create Free Trade Account</x-ui.button>
            <p class="mt-4 text-center text-sm text-ink">
                Already registered?
                <a href="{{ route('login') }}" class="font-semibold text-brand-blue underline">Log in</a>
            </p>
        </div>

        <ul class="space-y-3 border-t border-border pt-6 text-ink sm:col-span-2" data-register-benefits>
            @foreach (['Free wear trials for businesses', 'Dedicated account management', 'Access to real-time stock availability', '30-day credit terms, subject to approval'] as $benefit)
                <li class="flex items-center gap-3">
                    <svg aria-hidden="true" class="h-5 w-5 shrink-0 text-success" fill="none" stroke="currentColor" stroke-width="1.75" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12.75 11.25 15 15 9.75M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z"/></svg>
                    <span>{{ $benefit }}</span>
                </li>
            @endforeach
        </ul>
    </form>
</x-layouts.account>
