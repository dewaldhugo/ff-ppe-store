{{--
    Careers and Partnerships, in the storefront layout. Route: /careers (route name careers), linked from the footer (Company).

    The client's wording. Two doors, each a section with its copy on the left (35%) and its form in a grey box on the right (65%):
    "Career Opportunities" (a speculative application: App\Livewire\Careers\ApplicationForm) and "Become a Channel Partner"
    (App\Livewire\Careers\PartnerForm). Both email the same people as a new order. No commission rates are published, and no
    territory is promised: that is deliberate.
--}}
<x-layouts.storefront title="Careers & Partnerships" description="Careers and channel partnerships at Frontline Safety Gear: send a speculative application, or partner with us to introduce safety footwear, workwear and PPE to businesses in your network.">
    <article class="w-full" data-careers>
        <x-ui.section-heading title="Careers & Partnerships" tag="h1" />

        <h2 class="mt-10 text-2xl text-ink sm:text-3xl" data-careers-subheading>Grow with Frontline Safety Gear</h2>

        <div class="mt-4 max-w-4xl space-y-4 leading-relaxed text-ink" data-careers-intro>
            <p>We are building an ambitious, internationally focused safety footwear, workwear and PPE business dedicated to protecting frontline workers across a wide range of industries.</p>
            <p>As we expand our presence across the UK, Europe and international markets, we are always interested in connecting with talented individuals and commercially minded professionals who share our ambition.</p>
        </div>

        <hr class="mt-12 border-0 border-t border-border">

        <section id="careers" class="scroll-mt-24 pt-10" aria-labelledby="careers-heading" data-careers-opportunities>
            <div class="grid items-start gap-8 lg:grid-cols-[minmax(0,35fr)_minmax(0,65fr)] lg:gap-12">
                <div>
                    <h2 id="careers-heading" class="text-2xl text-brand-navy sm:text-3xl">Career Opportunities</h2>
                    <div class="mt-4 space-y-4 leading-relaxed text-ink">
                        <p>We welcome speculative applications from motivated individuals with experience in sales, business development, procurement, customer service, digital commerce and the safety industry.</p>
                        <p>If you believe your skills and experience could add value to our business, we would love to hear from you.</p>
                    </div>
                    <p class="mt-6"><x-ui.button href="#careers-form">Submit your CV and covering letter</x-ui.button></p>
                </div>

                <div id="careers-form" class="scroll-mt-24 rounded-lg border border-border bg-surface-muted p-6" data-careers-box>
                    <h3 class="text-xl font-semibold text-brand-navy">Send a speculative application</h3>
                    <div class="mt-4">
                        <livewire:careers.application-form />
                    </div>
                </div>
            </div>
        </section>

        <hr class="mt-12 border-0 border-t border-border">

        <section id="partners" class="scroll-mt-24 pt-10" aria-labelledby="partners-heading" data-careers-partners>
            <div class="grid items-start gap-8 lg:grid-cols-[minmax(0,35fr)_minmax(0,65fr)] lg:gap-12">
                <div>
                    <h2 id="partners-heading" class="text-2xl text-brand-navy sm:text-3xl">Become a Channel Partner</h2>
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
                    <p class="mt-6"><x-ui.button href="#partners-form">Apply to become a Channel Partner</x-ui.button></p>
                </div>

                <div id="partners-form" class="scroll-mt-24 rounded-lg border border-border bg-surface-muted p-6" data-partners-box>
                    <h3 class="text-xl font-semibold text-brand-navy">Channel partner application</h3>
                    <div class="mt-4">
                        <livewire:careers.partner-form />
                    </div>
                </div>
            </div>
        </section>
    </article>
</x-layouts.storefront>
