{{--
    The festive greeting as a centred pop-up over a dark overlay, shown once per visitor. Closing it (the X, Escape or a click
    on the overlay) is remembered in the browser (localStorage, key below), so it does not come back; change the key's year for
    next season. Nothing is rendered or downloaded once it has been dismissed, and without JavaScript it is never shown.
    A portrait picture on a phone, a wide one from sm. The words are part of the pictures, so the alt text repeats them.
    To retire it after the season, remove <x-home.seasonal-modal /> from home.blade.php.
--}}
<div
    x-data="{
        open: false,
        key: 'ff-seasonal-greeting-2026',
        init() {
            try {
                this.open = ! localStorage.getItem(this.key);
            } catch (e) {
                this.open = true;
            }
        },
        close() {
            this.open = false;
            try {
                localStorage.setItem(this.key, '1');
            } catch (e) {}
        },
    }"
    data-home-seasonal-modal
>
    <template x-if="open">
        <div
            class="fixed inset-0 z-50 flex items-center justify-center bg-black/75 p-4 print:hidden"
            role="dialog"
            aria-modal="true"
            aria-label="Season's Greetings from the Team"
            x-trap.noscroll="open"
            x-on:keydown.escape="close()"
            x-on:click.self="close()"
            data-home-seasonal-modal-overlay
        >
            {{-- The close button overlaps the picture's top right corner, half over the border and half outside it (the overlay's padding leaves room). --}}
            <div class="relative">
                <button
                    type="button"
                    class="absolute -right-3 -top-3 z-10 inline-flex size-11 items-center justify-center rounded-full bg-white text-ink shadow-lg ring-1 ring-black/20 transition-colors hover:bg-white/80 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-white"
                    aria-label="Close the greeting"
                    x-on:click="close()"
                    data-home-seasonal-modal-close
                >
                    <svg aria-hidden="true" class="size-6" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" d="M6 6l12 12M18 6 6 18"/></svg>
                </button>

                <picture>
                    <source media="(min-width: 640px)" srcset="{{ asset('images/home/seasonal/greetings-desktop.webp') }}" width="1344" height="756">
                    <img
                        src="{{ asset('images/home/seasonal/greetings-mobile.webp') }}"
                        width="756"
                        height="1344"
                        alt="Season's Greetings from the Team. Thank you for keeping your people safe this year. Wishing you a safe and joyful festive season. Father Christmas in a hard hat, safety glasses and hi-vis vest, giving a thumbs up in a warehouse."
                        class="block h-auto w-auto max-h-[calc(100dvh-3rem)] max-w-[min(64rem,calc(100vw-2rem))] rounded-lg border-4 border-white/90 shadow-2xl"
                        decoding="async"
                    >
                </picture>
            </div>
        </div>
    </template>
</div>
