{{--
    Careers and Partnerships, in the storefront layout. Route: /careers (route name careers), linked from the footer (Company).

    The client's wording. Two doors as two tabs under the intro: "Career Opportunities" (a spontaneous application:
    App\Livewire\Careers\ApplicationForm) and "Become a Channel Partner" (App\Livewire\Careers\PartnerForm). Each panel has its copy
    on the left (35%) and its form in a grey box on the right (65%). Both email the same people as a new order. No commission rates
    are published, and no territory is promised: that is deliberate.

    The tabs are Alpine: arrow keys, Home and End move between them, and /careers#partners (or #partners-form) opens the second.
    Both forms stay on the page (hidden, not removed), so what was typed in one is kept when you switch. Without JavaScript both
    panels are shown one under the other.
--}}
<x-layouts.storefront title="Careers & Partnerships" description="Careers and channel partnerships at Frontline Safety Gear: send a spontaneous application, or partner with us to introduce safety footwear, workwear and PPE to businesses in your network.">
    <article class="w-full" data-careers>
        <x-ui.section-heading title="Careers & Partnerships" tag="h1" />

        <h2 class="mt-10 text-2xl text-ink sm:text-3xl" data-careers-subheading>Grow with Frontline Safety Gear</h2>

        <div class="mt-4 max-w-4xl space-y-4 leading-relaxed text-ink" data-careers-intro>
            <p>We are building an ambitious, internationally focused safety footwear, workwear and PPE business dedicated to protecting frontline workers across a wide range of industries.</p>
            <p>As we expand our presence across the UK, Europe and international markets, we are always interested in connecting with talented individuals and commercially minded professionals who share our ambition.</p>
        </div>

        <div
            class="mt-10"
            x-data="{
                tab: 'careers',
                tabs: ['careers', 'partners'],
                init() {
                    const hash = window.location.hash;
                    if (hash === '#partners' || hash === '#partners-form') { this.tab = 'partners'; }
                },
                select(tab, focus = false) {
                    this.tab = tab;
                    window.history.replaceState(null, '', '#' + tab);
                    if (focus) { this.$nextTick(() => this.$refs[tab].focus()); }
                },
                move(step) {
                    const next = this.tabs[(this.tabs.indexOf(this.tab) + step + this.tabs.length) % this.tabs.length];
                    this.select(next, true);
                },
            }"
            data-careers-tabs
        >
            <div role="tablist" aria-label="Careers and partnerships" class="flex flex-wrap gap-x-8 gap-y-2 border-b border-border" x-on:keydown.arrow-right.prevent="move(1)" x-on:keydown.arrow-left.prevent="move(-1)" x-on:keydown.home.prevent="select('careers', true)" x-on:keydown.end.prevent="select('partners', true)">
                <button type="button" role="tab" id="tab-careers" x-ref="careers" aria-controls="careers" x-bind:aria-selected="(tab === 'careers').toString()" x-bind:tabindex="tab === 'careers' ? 0 : -1" x-on:click="select('careers')" class="-mb-px border-b-4 px-1 pb-3 text-lg font-semibold transition-colors sm:text-xl" x-bind:class="tab === 'careers' ? 'border-brand-teal text-brand-navy' : 'border-transparent text-ink-muted hover:text-ink'" data-careers-tab="careers" aria-selected="true">Career Opportunities</button>
                <button type="button" role="tab" id="tab-partners" x-ref="partners" aria-controls="partners" x-bind:aria-selected="(tab === 'partners').toString()" x-bind:tabindex="tab === 'partners' ? 0 : -1" x-on:click="select('partners')" class="-mb-px border-b-4 px-1 pb-3 text-lg font-semibold transition-colors sm:text-xl" x-bind:class="tab === 'partners' ? 'border-brand-teal text-brand-navy' : 'border-transparent text-ink-muted hover:text-ink'" data-careers-tab="partners" aria-selected="false" tabindex="-1">Become a Channel Partner</button>
            </div>

            <section id="careers" role="tabpanel" aria-labelledby="tab-careers" x-show="tab === 'careers'" class="scroll-mt-24 pt-8" data-careers-opportunities>
                <div class="grid items-start gap-8 lg:grid-cols-[minmax(0,35fr)_minmax(0,65fr)] lg:gap-12">
                    <div>
                        <h2 class="text-2xl text-brand-navy sm:text-3xl">Career Opportunities</h2>
                        <div class="mt-4 space-y-4 leading-relaxed text-ink">
                            <p>We welcome spontaneous applications from motivated individuals with experience in sales, business development, procurement, customer service, digital commerce and the safety industry.</p>
                            <p>If you believe your skills and experience could add value to our business, we would love to hear from you.</p>
                        </div>
                        {{-- A mosaic of the five category photos (public/images/categories, 640 square) across the full width of the column, in place of a button: the form is beside it. Decoration. --}}
                        <div class="mt-6 grid grid-cols-6 gap-2" data-careers-career-image>
                            @foreach (['safety-footwear', 'apparel', 'ppe-gear', 'non-safety-footwear', 'accessories'] as $handle)
                                <img src="{{ asset("images/categories/{$handle}.jpg") }}" alt="" width="640" height="640" loading="lazy" decoding="async" class="aspect-square w-full rounded-lg object-cover {{ $loop->index < 2 ? 'col-span-3' : 'col-span-2' }}" data-mosaic-tile="{{ $handle }}">
                            @endforeach
                        </div>
                    </div>

                    <div id="careers-form" class="scroll-mt-24 rounded-lg border border-border bg-surface-muted p-6" data-careers-box>
                        <h3 class="text-xl font-semibold text-brand-navy">Send a spontaneous application</h3>
                        <div class="mt-4">
                            <livewire:careers.application-form />
                        </div>
                    </div>
                </div>
            </section>

            <section id="partners" role="tabpanel" aria-labelledby="tab-partners" x-show="tab === 'partners'" x-cloak class="scroll-mt-24 pt-8" data-careers-partners>
                <div class="grid items-start gap-8 lg:grid-cols-[minmax(0,35fr)_minmax(0,65fr)] lg:gap-12">
                    <div>
                        <h2 class="text-2xl text-brand-navy sm:text-3xl">Become a Channel Partner</h2>
                        <div class="mt-4 space-y-4 leading-relaxed text-ink">
                            <p>Do you have established business relationships within a particular region, territory, country or industry?</p>
                            <p>We are looking to develop a network of independent commercial partners who can introduce Frontline Safety Gear to businesses requiring safety footwear, workwear and personal protective equipment.</p>
                            <p>Our partnership model allows you to leverage your existing professional network and generate additional income without the need to invest in stock, infrastructure, technology or supplier relationships.</p>
                        </div>

                        <h3 class="mt-6 text-xl font-semibold text-brand-navy">Why partner with Frontline?</h3>
                        <ul role="list" class="mt-3 list-disc space-y-2 pl-6 leading-relaxed text-ink" data-careers-benefits>
                            <li>Attractive performance-based commission opportunities.</li>
                            <li>Flexible, independent working arrangements.</li>
                            <li>Access to an extensive portfolio of established safety brands.</li>
                            <li>Dedicated commercial and operational support.</li>
                            <li>Opportunities to earn commission on repeat customer orders, subject to agreed terms.</li>
                            <li>No upfront investment or stockholding requirements.</li>
                        </ul>

                        <p class="mt-6 leading-relaxed text-ink">Whether you are an established industry professional, independent sales agent, consultant or well-connected business development specialist, we welcome the opportunity to explore how we could work together.</p>
                        {{-- A mosaic of six of the industry photos from the home page scroller (resources/images/industries, 240 by 224) across the full width of the column, in place of a button: the form is beside it. Decoration. --}}
                        <div class="mt-6 grid grid-cols-3 gap-2" data-careers-partner-image>
                            @foreach (['construction', 'logistics', 'oilandgas', 'automotive', 'medical', 'catering'] as $slug)
                                <picture class="block">
                                    <source type="image/webp" srcset="{{ Vite::asset("resources/images/industries/{$slug}.webp") }}">
                                    <img src="{{ Vite::asset("resources/images/industries/{$slug}.jpg") }}" alt="" width="240" height="224" loading="lazy" decoding="async" class="aspect-[240/224] w-full rounded-lg object-cover" data-mosaic-tile="{{ $slug }}">
                                </picture>
                            @endforeach
                        </div>
                    </div>

                    <div id="partners-form" class="scroll-mt-24 rounded-lg border border-border bg-surface-muted p-6" data-partners-box>
                        <h3 class="text-xl font-semibold text-brand-navy">Channel partner application</h3>
                        <div class="mt-4">
                            <livewire:careers.partner-form />
                        </div>
                    </div>
                </div>
            </section>
        </div>
    </article>
</x-layouts.storefront>
