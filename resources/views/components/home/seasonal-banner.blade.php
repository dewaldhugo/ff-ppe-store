{{-- The festive banner above the home page intro heading. A portrait picture on a phone, a wide one from sm. The words are part of the pictures, so the alt text repeats them. To retire it after the season, remove <x-home.seasonal-banner /> from home.blade.php. --}}
<picture {{ $attributes->class('mb-8 block overflow-hidden rounded') }} data-home-seasonal-banner>
    <source media="(min-width: 640px)" srcset="{{ asset('images/home/seasonal/greetings-desktop.webp') }}" width="1344" height="756">
    <img
        src="{{ asset('images/home/seasonal/greetings-mobile.webp') }}"
        width="756"
        height="1344"
        alt="Season's Greetings from the Team. Thank you for keeping your people safe this year. Wishing you a safe and joyful festive season. Father Christmas in a hard hat, safety glasses and hi-vis vest, giving a thumbs up in a warehouse."
        class="mx-auto h-auto w-full max-w-md sm:max-w-none"
        decoding="async"
    >
</picture>
