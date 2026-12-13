{{--
    Wear Trials page, in the storefront layout. Route: /wear-trials (route name wear-trials).

    The wording is the client's own. The request form is the Livewire component App\Livewire\WearTrials\RequestForm;
    it emails the same people as a new order (App\Domain\Enquiries\StaffMail). The email address in the copy is the
    store email (config store.email), so it follows a change there. The Register button is for visitors who are
    not signed in.
--}}
@php
    $emailHref = \App\Support\Store::emailHref();

    $steps = [
        ['title' => 'Pick Your Contenders', 'text' => 'Browse our product range and shortlist the styles that best fit your team’s daily demands.'],
        ['title' => 'Get Approved', 'text' => 'Register for a trade account so we can verify your business details.'],
        ['title' => 'Test on the Ground', 'text' => 'Once approved, we’ll ship free trial samples straight to your door so your crew can put them through their paces in real working conditions.'],
    ];
@endphp

<x-layouts.storefront title="Free PPE Wear Trials for Business" description="Free wear trials for approved business customers: test the comfort, build quality and durability of our PPE on the job before you place a bulk order." :canonical="route('wear-trials')">
    <x-ui.section-heading title="Wear Trials" tag="h1" />

    {{-- Two columns from md. Left: the pitch, then How It Works (the number sits in a circle beside each step's heading, the text under it). Right: the fit infographic. Both grids give the left column 35%. --}}
    <div class="mt-6 grid items-start gap-8 md:grid-cols-[minmax(0,35fr)_minmax(0,65fr)] md:gap-12" data-wear-trials-hero>
        <div>
            <p class="leading-relaxed text-ink" data-wear-trials-intro>Choosing the right ‘head to toe’ PPE for your workforce is a major decision, and specs on a screen only tell half the story. You need to see the build quality, feel the comfort, and test the durability on the job before placing a bulk order.</p>
            {{-- Demo copy: placeholder wording until the client supplies the final paragraph. --}}
            <p class="mt-4 leading-relaxed text-ink" data-wear-trials-more>Every team works differently. A site engineer, a warehouse picker and a kitchen porter all ask something else of their boots, gloves and eyewear, so we let your people try the kit in their own conditions, over a full shift and across the seasons, and tell you what they think. Their feedback, not a data sheet, should decide what you buy.</p>
            <p class="mt-4 text-lg font-semibold text-brand-navy" data-wear-trials-offer>That’s why we offer free Wear Trials to approved business customers.</p>

            <hr class="mt-10 border-0 border-t border-border" data-wear-trials-rule>

            <section class="mt-10" aria-labelledby="wear-trials-how" data-wear-trials-steps>
                <h2 id="wear-trials-how" class="text-2xl text-brand-navy sm:text-3xl">How It Works</h2>

                <ol class="mt-6 space-y-6">
                    @foreach ($steps as $step)
                        <li>
                            <div class="flex items-center gap-3">
                                <span class="flex size-8 shrink-0 items-center justify-center rounded-full bg-brand-teal text-sm font-semibold text-white" aria-hidden="true">{{ $loop->iteration }}</span>
                                <h3 class="text-lg font-semibold text-ink">{{ $step['title'] }}</h3>
                            </div>
                            <p class="mt-1 text-ink-muted">{{ $step['text'] }}</p>
                        </li>
                    @endforeach
                </ol>
            </section>
        </div>

        {{-- Fit is what a trial is for. --}}
        <img
            src="{{ asset('images/wear-trials/fit-and-safety.webp') }}"
            alt="Two workers in hard hats and high-visibility vests, with notes on what makes a vest fit well: ideal size and fit, well-fitting armholes, longer zippers, and a cut shaped for women, with narrower shoulders, more room in the chest, a tapered waist and room at the hips"
            width="915"
            height="772"
            class="h-auto w-full rounded-lg"
            data-wear-trials-image
        >
    </div>

    {{-- Below: the request form on the left, the Register box on the right (the Register box comes first on a phone). --}}
    <section class="mt-12 grid items-start gap-10 md:grid-cols-[minmax(0,35fr)_minmax(0,65fr)] md:gap-12" aria-labelledby="wear-trials-request">
        <div class="md:order-2 rounded-lg border border-border bg-surface-muted p-6" data-wear-trials-register>
            @guest('web')
                <h2 id="wear-trials-request" class="text-2xl text-brand-navy sm:text-3xl">Register Today</h2>
                <p class="mt-4 leading-relaxed text-ink" data-wear-trials-register-text>Register for free and simplify your workplace safety procurement. Access business pricing, real-time stock availability, free wear trials and dedicated account management.</p>
                <p class="mt-5"><x-ui.button :href="route('register')" data-wear-trials-register-link>Register today</x-ui.button></p>
            @else
                <h2 id="wear-trials-request" class="text-2xl text-brand-navy sm:text-3xl">Email your wear trial shortlist</h2>
            @endguest

            <p class="mt-5 leading-relaxed text-ink">
                @guest('web')Or email @else Email @endguest your wear trial shortlist directly to
                @if ($emailHref)
                    <a href="{{ $emailHref }}" class="font-semibold text-brand-blue underline" data-wear-trials-email>{{ \App\Support\Store::email() }}</a>.
                @else
                    <span class="font-semibold" data-wear-trials-email>{{ \App\Support\Store::email() }}</span>.
                @endif
            </p>
        </div>

        <div class="rounded-lg border border-border bg-surface-muted p-6 md:order-1" data-wear-trials-form-box>
            <h2 class="text-2xl text-brand-navy sm:text-3xl">Request a wear trial</h2>
            <div class="mt-6">
                <livewire:wear-trials.request-form />
            </div>
        </div>
    </section>
</x-layouts.storefront>
