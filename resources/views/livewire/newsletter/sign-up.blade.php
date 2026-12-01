{{-- The footer's newsletter sign-up (App\Livewire\Newsletter\SignUp), on the dark footer, alone in its own column. --}}
<div data-newsletter>
    <h2 id="footer-newsletter" class="text-sm font-semibold uppercase tracking-wider text-white/75">Newsletter</h2>

    @if ($subscribed)
        <p role="status" class="mt-3 rounded-md border border-brand-teal-bright bg-white/10 p-3 text-sm text-white" data-newsletter-success>
            Thank you, you are on the list. We will be in touch with news and offers.
        </p>
    @else
        <p class="mt-3 text-sm text-white/90">News, offers and new ranges, straight to your inbox.</p>

        <form wire:submit="subscribe" novalidate class="mt-3 space-y-2" aria-labelledby="footer-newsletter">
            <div>
                <label for="newsletter-email" class="sr-only">Email address</label>
                <input
                    id="newsletter-email"
                    type="email"
                    wire:model="email"
                    autocomplete="email"
                    maxlength="255"
                    placeholder="Your email address"
                    required
                    @error('email') aria-invalid="true" aria-describedby="newsletter-email-error" @enderror
                    class="block w-full rounded-md border border-border-strong bg-white px-3 py-2 text-sm text-ink placeholder:text-ink-muted focus:outline-none focus:ring-2 focus:ring-brand-teal-bright"
                    data-newsletter-email
                >
                @error('email')
                    <p id="newsletter-email-error" role="alert" class="mt-1 text-sm text-white" data-newsletter-error>{{ $message }}</p>
                @enderror
            </div>

            {{-- Honeypot: off screen and out of the tab order, so only a bot fills it. --}}
            <div class="absolute -left-[9999px]" aria-hidden="true">
                <label for="newsletter-website">Leave this empty</label>
                <input id="newsletter-website" type="text" wire:model="website" tabindex="-1" autocomplete="off">
            </div>

            <x-ui.button type="submit" variant="accent" class="w-full !py-2 text-sm" wire:loading.attr="disabled" data-newsletter-submit>Sign up</x-ui.button>

            <p class="text-xs text-white/80">We only use your email for this. See our <a href="{{ route('privacy') }}" class="underline hover:text-white">Privacy Policy</a>.</p>
        </form>
    @endif
</div>
