@php
    $links = [
        ['route' => 'tiger-grip', 'label' => 'Tiger Grip', 'active' => request()->routeIs('tiger-grip')],
        ['route' => 'brands', 'label' => 'Brands', 'active' => request()->routeIs('brands', 'brands.show')],
        ['route' => 'wear-trials', 'label' => 'Wear Trials', 'badge' => 'B2B', 'active' => request()->routeIs('wear-trials')],
        ['route' => 'videos', 'label' => 'Videos', 'active' => request()->routeIs('videos')],
        ['route' => 'about', 'label' => 'About', 'active' => request()->routeIs('about')],
        ['route' => 'careers', 'label' => 'Careers', 'active' => request()->routeIs('careers')],
        ['route' => 'contact', 'label' => 'Contact', 'active' => request()->routeIs('contact')],
    ];
    // The reference pages, as two links with an icon each beside the search (out of the main menu bar, which was left crowded) on
    // a large screen, and a group in the mobile drawer.
    $tools = [
        ['route' => 'size-guide', 'label' => 'Size Guide', 'icon' => 'size-guide', 'active' => request()->routeIs('size-guide')],
        ['route' => 'technical-features', 'label' => 'Technical Features', 'icon' => 'technical-features', 'active' => request()->routeIs('technical-features')],
    ];
    // The free PPE scorecard is the survey on its own address (config/store.php), so it opens in a new tab; with no address set it is left out.
    if (filled(config('store.ppe_health_check_url'))) {
        $tools[] = ['url' => (string) config('store.ppe_health_check_url'), 'label' => 'PPE Scorecard', 'icon' => 'scorecard', 'active' => false, 'external' => true];
    }
    // The menu bar is the deep teal (brand-teal) with white links (5.4:1). Every link is a tab: the page you are on gets the lighter teal
    // (brand-teal-active, 4.6:1 with white) and an amber underline (brand-orange), and a hovered one a faint white wash. Every tab reserves
    // the same 4px underline, so nothing shifts when the current one changes.
    // The mobile menu's "Services and Knowledge" group: the Tools links, plus Videos and Wear Trials (which stay in the main menu bar on a large
    // screen, and so are left out of the drawer's own list), in this order.
    $byIcon = collect($tools)->keyBy('icon');
    $drawerTools = array_values(array_filter([
        $byIcon->get('size-guide'),
        $byIcon->get('technical-features'),
        ['route' => 'videos', 'label' => 'Videos', 'icon' => 'video', 'active' => request()->routeIs('videos')],
        $byIcon->get('scorecard'),
        ['route' => 'wear-trials', 'label' => 'Wear Trials', 'badge' => 'B2B', 'icon' => 'wear-trials', 'active' => request()->routeIs('wear-trials')],
    ]));
    $drawerLinks = array_values(array_filter($links, fn (array $link): bool => ! in_array($link['route'], ['videos', 'wear-trials'], true)));
    $navLink = fn (bool $active): string => 'inline-flex items-center gap-2 border-b-4 px-4 py-3 font-semibold text-white transition-colors '
        .($active ? 'border-brand-orange bg-brand-teal-active' : 'border-transparent hover:bg-white/10');
    $productsActive = request()->routeIs('shop', 'category', 'product');
    // A faint vertical hairline before every main menu item but the first: 1px wide, 1rem tall, centred on the tab, white at 25% so it
    // shows on the teal bar without adding weight.
    $navDivider = 'relative before:absolute before:left-0 before:top-1/2 before:h-4 before:w-px before:-translate-y-1/2 before:bg-white/25';
    $drawerLink = fn (bool $active): string => 'block py-3 font-semibold '.($active ? 'text-brand-blue' : 'text-ink');
    $phoneHref = \App\Support\Store::phoneHref();
    $emailHref = \App\Support\Store::emailHref();
@endphp

<header
    class="relative z-30"
    x-data="{ drawer: false, mega: false }"
    x-on:keydown.escape.window="if (mega) { mega = false; $refs.productsButton.focus(); } drawer = false;"
>
    {{-- Top bar --}}
    <div class="surface-dark bg-brand-charcoal text-xs text-white sm:text-sm">
        <x-ui.container class="flex flex-wrap items-center justify-between gap-x-6 gap-y-1 py-2.5">
            @php
                // Small buttons on the dark grey bar: outline for the main action, teal fill for Register.
                $barButton = 'inline-flex items-center rounded-md border px-3 py-1 font-semibold transition-colors';
                $barOutline = $barButton.' border-white text-white hover:bg-white hover:text-brand-navy';
                $barFilled = $barButton.' border-brand-teal bg-brand-teal text-white hover:border-white hover:bg-white hover:text-brand-navy';
            @endphp

            <ul class="flex flex-wrap items-center gap-x-5" data-top-bar-contact>
                <li class="flex items-center gap-1.5">
                    <svg aria-hidden="true" class="h-4 w-4 shrink-0" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" data-top-bar-icon="phone"><path stroke-linecap="round" stroke-linejoin="round" d="M2.25 6.75c0 8.284 6.716 15 15 15h2.25a2.25 2.25 0 0 0 2.25-2.25v-1.372c0-.516-.351-.966-.852-1.091l-4.423-1.106c-.44-.11-.902.055-1.173.417l-.97 1.293c-.282.376-.769.542-1.21.38a12.035 12.035 0 0 1-7.143-7.143c-.162-.441.004-.928.38-1.21l1.293-.97c.363-.271.527-.734.417-1.173L6.963 3.102a1.125 1.125 0 0 0-1.091-.852H4.5A2.25 2.25 0 0 0 2.25 4.5v2.25Z"/></svg>
                    @if ($phoneHref)
                        <a href="{{ $phoneHref }}" class="hover:underline">{{ \App\Support\Store::phone() }}</a>
                    @else
                        <span data-store-phone>{{ \App\Support\Store::phone() }}</span>
                    @endif
                </li>
                <li class="hidden items-center gap-1.5 sm:flex">
                    <svg aria-hidden="true" class="h-4 w-4 shrink-0" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" data-top-bar-icon="email"><path stroke-linecap="round" stroke-linejoin="round" d="M21.75 6.75v10.5a2.25 2.25 0 0 1-2.25 2.25h-15a2.25 2.25 0 0 1-2.25-2.25V6.75m19.5 0A2.25 2.25 0 0 0 19.5 4.5h-15a2.25 2.25 0 0 0-2.25 2.25m19.5 0v.243a2.25 2.25 0 0 1-1.07 1.916l-7.5 4.615a2.25 2.25 0 0 1-2.36 0L3.32 8.91a2.25 2.25 0 0 1-1.07-1.916V6.75"/></svg>
                    @if ($emailHref)
                        <a href="{{ $emailHref }}" class="hover:underline">{{ \App\Support\Store::email() }}</a>
                    @else
                        <span data-store-email>{{ \App\Support\Store::email() }}</span>
                    @endif
                </li>
                {{-- Where we deliver, the flags the same size as on the product page (33px wide, the EU's 1px taller), as image files (public/images/flags): a template may not hold a colour code, and a flag emoji shows as the letters GB on Windows. The EU follows the same switch as the product page label (STORE_EU_DELIVERY), so the bar never says EU while the store delivers to the UK only. --}}
                <li class="hidden items-center gap-1.5 sm:flex" data-top-bar-flags>
                    <img src="{{ asset('images/flags/gb.svg') }}" alt="United Kingdom" width="33" height="22" class="hidden h-[22px] w-[33px] shrink-0 sm:block rounded-[3px] border border-white/30 object-cover" data-flag="uk">
                    @if (\App\Support\Store::euDelivery())
                        <img src="{{ asset('images/flags/eu.svg') }}" alt="European Union" width="33" height="23" class="hidden h-[23px] w-[33px] shrink-0 sm:block rounded-[3px] border border-white/30 object-cover" data-flag="eu">
                    @endif
                    <span class="font-semibold sm:ml-0.5" data-top-bar-delivery>Delivery: UK{{ \App\Support\Store::euDelivery() ? ', EU' : '' }}</span>
                </li>
            </ul>

            <ul class="flex flex-wrap items-center gap-x-2" data-top-bar-account>
                @if ($customer)
                    <li class="flex max-w-[16rem] items-center gap-2 sm:max-w-sm" data-account-name>
                        <svg aria-hidden="true" class="h-5 w-5 shrink-0" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M15.75 6.75a3.75 3.75 0 1 1-7.5 0 3.75 3.75 0 0 1 7.5 0ZM4.5 20.25a7.5 7.5 0 0 1 15 0"/></svg>
                        <span class="truncate font-semibold" title="{{ $customer->name }}{{ $companyName ? ' ['.$companyName.']' : '' }}">{{ $customer->name }}@if ($companyName) <span class="font-normal">[{{ $companyName }}]</span>@endif</span>
                    </li>
                    {{-- The account menu. Without JavaScript "My account" is a plain link to the account page, which has the same menu. --}}
                    <li class="relative" x-data="{ open: false }" x-on:keydown.escape="open = false" x-on:click.outside="open = false" data-account-menu>
                        <a
                            href="{{ route('account') }}"
                            class="{{ $barOutline }} after:ml-1.5 after:content-['▾']"
                            aria-haspopup="menu"
                            x-bind:aria-expanded="open.toString()"
                            x-on:click.prevent="open = ! open"
                            data-account-link>My account</a>
                        {{-- A div, not a list: the top bar is a list of lists. --}}
                        <div x-show="open" x-cloak role="menu" class="absolute right-0 top-full z-50 mt-2 w-48 rounded-md border border-border bg-white py-1 text-sm text-ink shadow-lg" data-account-menu-list>
                            <a role="menuitem" href="{{ route('account') }}" class="block px-4 py-2 hover:bg-surface-muted" data-menu-details>My details</a>
                            <a role="menuitem" href="{{ route('account.orders') }}" class="block px-4 py-2 hover:bg-surface-muted" data-menu-orders>Orders</a>
                            <a role="menuitem" href="{{ route('account.invoices') }}" class="block px-4 py-2 hover:bg-surface-muted" data-menu-invoices>Invoices</a>
                            <a role="menuitem" href="{{ route('account.addresses') }}" class="block px-4 py-2 hover:bg-surface-muted" data-menu-addresses>Addresses</a>
                            <a role="menuitem" href="{{ route('favourites') }}" class="block px-4 py-2 hover:bg-surface-muted" data-menu-favourites>Favourites</a>
                            <div class="my-1 border-t border-border"></div>
                            <a role="menuitem" href="{{ route('delivery') }}" class="block px-4 py-2 text-ink-muted hover:bg-surface-muted" data-menu-delivery>Delivery information</a>
                            <a role="menuitem" href="{{ route('returns') }}" class="block px-4 py-2 text-ink-muted hover:bg-surface-muted" data-menu-returns>Returns and refunds</a>
                        </div>
                    </li>
                    <li>
                        <form method="POST" action="{{ route('logout') }}">
                            @csrf
                            <button type="submit" class="{{ $barOutline }}" data-logout-button>Log out</button>
                        </form>
                    </li>
                @else
                    <li><a href="{{ route('login') }}" class="{{ $barOutline }}" data-login-link>Log in</a></li>
                    <li><a href="{{ route('register') }}" class="{{ $barFilled }}" data-register-link>Register</a></li>
                @endif
            </ul>
        </x-ui.container>
    </div>

    {{-- Main bar --}}
    <div class="border-b border-border bg-white">
        <x-ui.container class="flex flex-wrap items-center gap-x-3 gap-y-3 py-4 sm:gap-x-6">
            <button
                type="button"
                class="no-js:hidden -ml-2 inline-flex h-11 w-11 items-center justify-center rounded-md text-brand-blue hover:bg-surface-muted lg:hidden"
                aria-label="Open menu"
                aria-controls="mobile-menu"
                aria-expanded="false"
                x-bind:aria-expanded="drawer.toString()"
                x-on:click="drawer = true"
                x-ref="drawerButton"
            >
                <svg aria-hidden="true" class="h-6 w-6" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" d="M4 6h16M4 12h16M4 18h16"/></svg>
            </button>

            <a href="{{ route('home') }}" class="shrink-0" data-site-logo>
                <x-storefront.logo />
            </a>

            {{-- The search box takes the room between the logo and the Tools links (lg:flex-1), so those end at the right edge of the container (before the favourites and cart, when signed in). --}}
            <form action="{{ route('search') }}" method="get" role="search"
                class="order-last flex w-full gap-2 lg:order-none lg:w-auto lg:flex-1"
                x-data="{
                    q: @js(request()->routeIs('search') ? (string) request('q') : ''),
                    results: [],
                    all: null,
                    open: false,
                    active: -1,
                    seq: 0,
                    async suggest() {
                        const term = this.q.trim();
                        if (term.length < 2) { this.results = []; this.all = null; this.open = false; return; }
                        const mine = ++this.seq;
                        try {
                            const response = await fetch('{{ route('search.suggest') }}?q=' + encodeURIComponent(term), { headers: { 'Accept': 'application/json' } });
                            if (! response.ok || mine !== this.seq) return;
                            const data = await response.json();
                            this.results = data.products;
                            this.all = data.all;
                            this.active = -1;
                            this.open = this.results.length > 0;
                        } catch (error) {
                            this.open = false;
                        }
                    },
                    move(step) {
                        if (! this.open) return;
                        this.active = (this.active + step + this.results.length) % this.results.length;
                    },
                }"
                x-on:click.outside="open = false"
                x-on:keydown.escape="open = false"
            >
                <label for="site-search" class="sr-only">Search products</label>
                {{-- Suggestions drop below the box as you type (two letters on); the box still submits to /search without JavaScript. --}}
                <div class="relative min-w-0 flex-1">
                    <input
                        id="site-search"
                        type="search"
                        name="q"
                        x-model="q"
                        autocomplete="off"
                        role="combobox"
                        aria-autocomplete="list"
                        aria-controls="site-search-suggestions"
                        aria-expanded="false"
                        x-bind:aria-expanded="open.toString()"
                        x-on:input.debounce.200ms="suggest()"
                        x-on:keydown.arrow-down.prevent="move(1)"
                        x-on:keydown.arrow-up.prevent="move(-1)"
                        x-on:keydown.enter="if (active >= 0) { $event.preventDefault(); window.location = results[active].url }"
                        value="{{ request()->routeIs('search') ? request('q') : '' }}"
                        placeholder="Search by name, brand or safety class"
                        class="h-11 w-full rounded-md border border-border-strong bg-surface-muted px-3 text-sm"
                    >

                    <ul id="site-search-suggestions" role="listbox" x-show="open" x-cloak class="absolute left-0 right-0 top-full z-40 mt-1 overflow-hidden rounded-md border border-border bg-white shadow-lg" data-search-suggestions>
                        <template x-for="(item, i) in results" x-bind:key="item.url">
                            <li role="option" x-bind:aria-selected="(active === i).toString()">
                                <a x-bind:href="item.url" class="flex items-center gap-3 px-3 py-2 text-sm hover:bg-surface-muted" x-bind:class="active === i && 'bg-surface-muted'">
                                    <img x-show="item.image" x-bind:src="item.image" alt="" width="40" height="40" class="size-10 shrink-0 rounded object-contain">
                                    <span class="min-w-0">
                                        <span class="block truncate font-semibold text-ink" x-text="item.name"></span>
                                        <span class="block truncate text-xs text-ink-muted" x-text="item.brand"></span>
                                    </span>
                                </a>
                            </li>
                        </template>
                        <li x-show="all" class="border-t border-border">
                            <a x-bind:href="all ? all.url : '#'" class="block px-3 py-2 text-sm font-semibold text-brand-blue hover:bg-surface-muted">See all <span x-text="all ? all.total : ''"></span> results</a>
                        </li>
                    </ul>
                </div>
                <x-ui.button type="submit" class="h-11 gap-2 px-5! text-sm!">
                    <svg aria-hidden="true" class="h-4 w-4 shrink-0" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><circle cx="11" cy="11" r="7"/><path stroke-linecap="round" d="m20 20-3.5-3.5"/></svg>
                    Search
                </x-ui.button>
            </form>

            {{--
                The Tools, beside the search (large screens; the mobile drawer has the same links): two links, each with its icon.
                The words show from xl; below that the icon stands alone, with the name for a screen reader and as a tooltip.
            --}}
            <ul class="hidden items-center gap-2 lg:flex" aria-label="Tools" data-tools-menu>
                @foreach ($tools as $tool)
                    <li>
                        <a
                            href="{{ $tool['url'] ?? route($tool['route']) }}"
                            title="{{ $tool['label'] }}"
                            class="inline-flex items-center gap-2 rounded-md border border-border-strong px-3 py-2.5 text-sm font-semibold text-brand-navy hover:bg-surface-muted {{ $tool['active'] ? 'bg-surface-muted' : '' }}"
                            @if ($tool['active']) aria-current="page" @endif
                            @if ($tool['external'] ?? false) target="_blank" rel="noopener" @endif
                            data-tool-link
                        >
                            <x-storefront.tool-icon :name="$tool['icon']" />
                            <span class="sr-only xl:not-sr-only">{{ $tool['label'] }}</span>
                            @if ($tool['external'] ?? false)<span class="sr-only"> (opens in a new tab)</span>@endif
                        </a>
                    </li>
                @endforeach
            </ul>

            {{-- Guests cannot see prices or order, so they get no cart. --}}
            @if ($customer)
            {{-- Saved products. The count is kept current by the heart buttons (favourites-updated). --}}
            <a
                href="{{ route('favourites') }}"
                class="relative ml-auto inline-flex h-11 w-11 items-center justify-center rounded-md text-brand-blue hover:bg-surface-muted"
                aria-label="Favourites, {{ $favouriteCount }} saved"
                data-favourites-link
                x-data="{ count: {{ $favouriteCount }} }"
                x-on:favourites-updated.window="count = $event.detail.count"
                x-bind:aria-label="'Favourites, ' + count + ' saved'"
            >
                <svg aria-hidden="true" class="h-6 w-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linejoin="round" stroke-linecap="round" data-heart-icon><path d="M12 20.5s-7.5-4.6-7.5-10.2A4.3 4.3 0 0 1 12 7.6a4.3 4.3 0 0 1 7.5 2.7c0 5.6-7.5 10.2-7.5 10.2Z"/></svg>
                <span aria-hidden="true" data-favourites-count x-show="count > 0" x-text="count" @if ($favouriteCount === 0) style="display: none" @endif class="absolute -right-0.5 -top-0.5 flex h-5 min-w-5 items-center justify-center rounded-full bg-brand-teal px-1 text-xs font-bold text-white">{{ $favouriteCount }}</span>
            </a>

            {{--
                Hovering or focusing the icon drops down the mini cart (large screens; on a touch screen
                the icon is simply a link). The panel sits flush against the icon, so the pointer can
                cross to it without the wrapper's mouseleave firing.
            --}}
            <div
                class="relative lg:ml-0"
                x-data="{ open: false }"
                x-on:mouseenter="open = true; Livewire.dispatch('mini-cart-open')"
                x-on:mouseleave="open = false"
                x-on:focusin="open = true; Livewire.dispatch('mini-cart-open')"
                x-on:focusout="if (! $el.contains($event.relatedTarget)) open = false"
                x-on:keydown.escape="open = false"
                data-mini-cart-wrapper
            >
            <a
                href="{{ route('cart') }}"
                class="relative inline-flex h-11 w-11 items-center justify-center rounded-md text-brand-blue hover:bg-surface-muted lg:ml-0"
                aria-label="Cart, {{ $cartCount }} {{ Str::plural('item', $cartCount) }}"
                data-cart-link
                {{-- The product page and the cart page announce the new count with a cart-updated event. --}}
                x-data="{ count: {{ $cartCount }} }"
                x-on:cart-updated.window="count = $event.detail.count"
                x-bind:aria-label="'Cart, ' + count + (count === 1 ? ' item' : ' items')"
            >
                <svg aria-hidden="true" class="h-6 w-6" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M6 7h12l-1 13H7L6 7Zm3 0V6a3 3 0 0 1 6 0v1"/></svg>
                <span aria-hidden="true" data-cart-count x-text="count" class="absolute -right-0.5 -top-0.5 flex h-5 min-w-5 items-center justify-center rounded-full bg-brand-teal px-1 text-xs font-bold text-white">{{ $cartCount }}</span>
            </a>

            {{-- The cart page is already open when you are on it. --}}
            @unless (request()->routeIs('cart'))
                <div x-show="open" x-cloak class="absolute right-0 top-full z-40 pt-2 max-lg:hidden" data-mini-cart-panel>
                    <livewire:cart.mini-cart />
                </div>
            @endunless
            </div>
            @endif
        </x-ui.container>
    </div>

    {{-- Main navigation. Below the lg breakpoint it is the drawer; without JavaScript the plain links show at every size. --}}
    <nav aria-label="Main" class="relative hidden bg-brand-teal no-js:block lg:block">
        <x-ui.container>
            <ul class="surface-teal flex flex-wrap items-stretch">
                <li>
                    <a href="{{ route('home') }}" class="{{ $navLink(request()->routeIs('home')) }}" @if (request()->routeIs('home')) aria-current="page" @endif>Home</a>
                </li>

                <li class="{{ $navDivider }}">
                    <button
                        type="button"
                        class="no-js:hidden {{ $navLink($productsActive) }} inline-flex items-center gap-1"
                        aria-expanded="false"
                        aria-controls="products-menu"
                        x-bind:aria-expanded="mega.toString()"
                        x-on:click="mega = ! mega"
                        x-ref="productsButton"
                        data-products-button
                    >
                        Products
                        <svg aria-hidden="true" class="h-4 w-4 transition-transform" x-bind:class="mega && 'rotate-180'" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="m6 9 6 6 6-6"/></svg>
                    </button>
                    {{-- Only without JavaScript. It must not share $navLink: its inline-block would override hidden. --}}
                    <a href="{{ route('shop') }}" class="hidden no-js:inline-flex items-center border-b-4 px-4 py-3 font-semibold text-white {{ $productsActive ? 'border-brand-orange bg-brand-teal-active' : 'border-transparent hover:bg-white/10' }}" data-products-link>Products</a>
                </li>

                @foreach ($links as $link)
                    <li class="{{ $navDivider }}">
                        <a href="{{ route($link['route']) }}" class="{{ $navLink($link['active']) }}" @if ($link['active']) aria-current="page" @endif>{{ $link['label'] }}@if (! empty($link['badge'])) <span class="rounded bg-brand-orange px-1.5 py-0.5 text-[0.58781rem] font-bold leading-none text-brand-navy" data-nav-badge>{{ $link['badge'] }}</span>@endif</a>
                    </li>
                @endforeach
            </ul>
        </x-ui.container>

        {{--
            The Products menu: every top-level category as a column (a heading with its count, then the sub-categories with the most
            products, App\Domain\Catalogue\Menu\CategoryMenu::columns, config/menu.php), and under them a panel with the standards, the
            brands and a few links (MenuPanel). The count follows each name, so the eye does not cross the column to find it.
        --}}
        <div
            id="products-menu"
            x-show="mega"
            x-cloak
            x-on:click.outside="mega = false"
            class="absolute inset-x-0 top-full border-t-2 border-brand-teal bg-surface-nav shadow-lg"
        >
            <x-ui.container class="py-6">
                <div class="mb-5 flex flex-wrap items-center justify-between gap-x-6 gap-y-2">
                    <a href="{{ route('shop') }}" class="inline-flex items-center gap-1.5 font-semibold text-brand-blue hover:underline">All products <span aria-hidden="true">&rarr;</span></a>

                    @if ($menuPanel['links'] !== [])
                        <ul class="flex flex-wrap gap-2" data-menu-links>
                            @foreach ($menuPanel['links'] as $link)
                                {{-- The first link is navy and the second teal (both turn to the other on hover); any more are teal. --}}
                                <li><x-ui.button :href="$link['url']" class="border-2 border-transparent px-4! py-1.5! text-sm! {{ $loop->first ? 'bg-brand-navy! hover:bg-brand-teal!' : '' }}">{{ $link['label'] }}</x-ui.button></li>
                            @endforeach
                        </ul>
                    @endif
                </div>

                <ul class="grid gap-x-6 gap-y-6 sm:grid-cols-2 lg:grid-cols-5" data-menu-categories>
                    @foreach ($menuColumns as $category)
                        <li data-menu-column>
                            <a href="{{ $category['url'] }}" class="flex items-center justify-between gap-3 border-b-2 border-brand-teal pb-2 font-bold text-brand-navy hover:underline" data-menu-heading>
                                <span>{{ $category['label'] }}</span>
                                @if ($category['count'] !== null)
                                    <span class="rounded-full bg-white px-2 py-0.5 text-xs font-semibold text-ink-muted" data-count>{{ $category['count'] }}</span>
                                @endif
                            </a>
                            @if ($category['children'] !== [])
                                <ul class="mt-2 space-y-0.5" data-menu-children>
                                    @foreach ($category['children'] as $child)
                                        <li>
                                            <a href="{{ $child['url'] }}" class="-mx-2 flex items-baseline gap-2 rounded px-2 py-1.5 text-sm text-ink transition-colors hover:bg-brand-teal-light hover:text-brand-navy">
                                                <span>{{ $child['label'] }}</span>
                                                @if ($child['count'] !== null)
                                                    <span class="text-xs text-ink-muted" data-count>{{ $child['count'] }}</span>
                                                @endif
                                            </a>
                                        </li>
                                    @endforeach
                                </ul>
                            @endif
                            @if ($category['more'])
                                <a href="{{ $category['url'] }}" class="-mx-2 mt-1 inline-flex items-center gap-1 rounded px-2 py-1.5 text-sm font-semibold text-brand-blue hover:underline" data-menu-view-all>View all {{ $category['label'] }} <span aria-hidden="true">&rarr;</span></a>
                            @endif
                        </li>
                    @endforeach
                </ul>

                @if ($menuPanel['standards'] !== [] || $menuPanel['brands'] !== [])
                    <div class="mt-6 flex flex-col gap-x-10 gap-y-5 border-t border-border-strong/30 pt-5 lg:flex-row lg:items-start" data-menu-panel>
                        @if ($menuPanel['standards'] !== [])
                            <div data-menu-standards>
                                <p class="text-xs font-bold uppercase tracking-wide text-ink-muted">{{ config('menu.panel.standards_title') }}</p>
                                <ul class="mt-2 flex flex-wrap gap-2">
                                    @foreach ($menuPanel['standards'] as $chip)
                                        <li><a href="{{ $chip['url'] }}" class="inline-block rounded-full border border-brand-teal bg-white px-3 py-1 text-sm font-semibold text-brand-navy transition-colors hover:bg-brand-teal-light">{{ $chip['label'] }}</a></li>
                                    @endforeach
                                </ul>
                            </div>
                        @endif

                        @if ($menuPanel['brands'] !== [])
                            <div data-menu-brands>
                                <p class="text-xs font-bold uppercase tracking-wide text-ink-muted">{{ config('menu.panel.brands_title') }}</p>
                                {{-- Every brand takes the same place in the row. A brand in config/menu.php (brand_tiles) is a coloured tile with a logo made for that colour; the others are their plain logo. Each is grey until hovered or focused, and does not move. --}}
                                <div class="mt-1 flex flex-wrap items-center gap-x-5 gap-y-2">
                                <ul class="flex flex-wrap items-center gap-x-2">
                                    @foreach ($menuPanel['brands'] as $brand)
                                        <li>
                                            <a href="{{ $brand['url'] }}" class="flex items-center justify-center rounded-md text-ink grayscale transition duration-200 hover:grayscale-0 focus-visible:grayscale-0 {{ ($brand['tile'] ?? null) ? 'h-10 w-28' : 'h-14 w-[7.75rem]' }}" title="{{ $brand['name'] }}" @if ($brand['tile'] ?? null) style="background-color: #{{ $brand['tile']['background'] }}" data-menu-brand-tile @endif>
                                                @if ($brand['tile'] ?? null)
                                                    <img src="{{ $brand['tile']['logo'] }}" alt="" loading="lazy" decoding="async" class="max-h-[2.45rem] max-w-[6.05rem] object-contain">
                                                @elseif ($brand['logo'] !== null)
                                                    <img src="{{ $brand['logo'] }}" alt="" loading="lazy" decoding="async" width="360" height="240" class="h-full w-full object-contain">
                                                @else
                                                    <span aria-hidden="true" class="line-clamp-2 break-words px-2 text-center text-sm font-semibold leading-tight">{{ $brand['name'] }}</span>
                                                @endif
                                                <span class="sr-only">{{ $brand['name'] }}</span>
                                            </a>
                                        </li>
                                    @endforeach
                                </ul>

                                @if ($menuPanel['brandTotal'] > 0)
                                    <a href="{{ route('brands') }}" class="inline-flex items-center gap-1.5 text-sm font-semibold text-brand-blue hover:underline" data-menu-all-brands>View all {{ $menuPanel['brandTotal'] }} brands <span aria-hidden="true">&rarr;</span></a>
                                @endif
                                </div>
                            </div>
                        @endif

                    </div>
                @endif
            </x-ui.container>
        </div>
    </nav>

    {{-- Mobile drawer. x-show and x-trap sit on the same element, as Alpine's focus plugin expects. --}}
    <div x-show="drawer" x-cloak class="fixed inset-0 z-40 bg-brand-navy/60 lg:hidden" aria-hidden="true" x-on:click="drawer = false"></div>

    <div
        id="mobile-menu"
        role="dialog"
        aria-modal="true"
        aria-label="Menu"
        x-show="drawer"
        x-cloak
        x-trap.noscroll="drawer"
        class="fixed inset-y-0 left-0 z-50 w-full max-w-sm overflow-y-auto bg-white p-6 shadow-xl lg:hidden"
    >
            <div class="flex items-center justify-between">
                <x-storefront.logo />
                <button
                    type="button"
                    class="-mr-2 inline-flex h-11 w-11 items-center justify-center rounded-md text-brand-blue hover:bg-surface-muted"
                    aria-label="Close menu"
                    x-on:click="drawer = false"
                >
                    <svg aria-hidden="true" class="h-6 w-6" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" d="M6 6l12 12M18 6 6 18"/></svg>
                </button>
            </div>

            <nav aria-label="Mobile" class="mt-6">
                <ul class="divide-y divide-border text-lg">
                    <li><a href="{{ route('home') }}" class="block py-3 font-semibold text-ink">Home</a></li>

                    <li>
                        <a href="{{ route('shop') }}" class="block py-3 font-semibold text-ink">Products</a>

                        <ul class="mb-3 space-y-1 border-l-2 border-brand-teal pl-4 text-base" data-drawer-categories>
                            {{-- The same link as the desktop Products menu. --}}
                            <li><a href="{{ route('shop') }}" class="block py-2 font-semibold text-brand-blue" data-drawer-all-products>All products</a></li>
                            @foreach ($categories as $category)
                                <li x-data="{ open: false }">
                                    @if ($category['children'] !== [])
                                        <button
                                            type="button"
                                            class="flex w-full items-center justify-between py-2 text-left font-semibold text-ink"
                                            aria-expanded="false"
                                            aria-controls="drawer-category-{{ $loop->index }}"
                                            x-bind:aria-expanded="open.toString()"
                                            x-on:click="open = ! open"
                                        >
                                            {{ $category['name'] }}
                                            {{-- A rounded plus in a circle that becomes a minus when the group is open (the upright stroke fades out). --}}
                                            <svg aria-hidden="true" class="h-6 w-6 shrink-0 text-brand-teal-active" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" viewBox="0 0 24 24" data-drawer-toggle-icon>
                                                <circle cx="12" cy="12" r="9"/>
                                                <path d="M8.5 12h7"/>
                                                <path d="M12 8.5v7" class="origin-center transition duration-200" x-bind:class="open && 'scale-y-0 opacity-0'"/>
                                            </svg>
                                        </button>

                                        <ul id="drawer-category-{{ $loop->index }}" x-show="open" x-cloak class="space-y-1 pb-2 pl-4 text-ink-muted">
                                            <li><a href="{{ $category['url'] }}" class="block py-1.5 font-semibold text-brand-blue">All {{ $category['name'] }}</a></li>
                                            @foreach ($category['children'] as $child)
                                                <li><a href="{{ $child['url'] }}" class="block py-1.5">{{ $child['name'] }}</a></li>
                                            @endforeach
                                        </ul>
                                    @else
                                        <a href="{{ $category['url'] }}" class="block py-2 font-semibold text-ink">{{ $category['name'] }}</a>
                                    @endif
                                </li>
                            @endforeach
                        </ul>
                    </li>

                    {{-- Services and Knowledge: the Tools pages beside the search plus Videos and Wear Trials, collapsed until opened, with the same plus and minus as the categories. --}}
                    <li x-data="{ open: false }">
                        <button
                            type="button"
                            class="flex w-full items-center justify-between py-3 text-left font-semibold text-ink"
                            aria-expanded="false"
                            aria-controls="drawer-tools"
                            x-bind:aria-expanded="open.toString()"
                            x-on:click="open = ! open"
                            data-drawer-tools-toggle
                        >
                            Services and Knowledge
                            <svg aria-hidden="true" class="h-6 w-6 shrink-0 text-brand-teal-active" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" viewBox="0 0 24 24" data-drawer-toggle-icon>
                                <circle cx="12" cy="12" r="9"/>
                                <path d="M8.5 12h7"/>
                                <path d="M12 8.5v7" class="origin-center transition duration-200" x-bind:class="open && 'scale-y-0 opacity-0'"/>
                            </svg>
                        </button>

                        <ul id="drawer-tools" x-show="open" x-cloak class="mb-3 space-y-1 border-l-2 border-brand-teal pl-4 text-base" data-drawer-tools>
                            @foreach ($drawerTools as $tool)
                                <li>
                                    <a href="{{ $tool['url'] ?? route($tool['route']) }}" class="flex items-center gap-2 py-2 font-semibold {{ $tool['active'] ? 'text-brand-blue' : 'text-ink' }}" @if ($tool['active']) aria-current="page" @endif @if ($tool['external'] ?? false) target="_blank" rel="noopener" @endif>
                                        <x-storefront.tool-icon :name="$tool['icon']" />
                                        {{ $tool['label'] }}@if (! empty($tool['badge'])) <span class="rounded bg-brand-orange px-1.5 py-0.5 text-[0.58781rem] font-bold leading-none text-brand-navy" data-nav-badge>{{ $tool['badge'] }}</span>@endif @if ($tool['external'] ?? false)<span class="sr-only"> (opens in a new tab)</span>@endif
                                    </a>
                                </li>
                            @endforeach
                        </ul>
                    </li>

                    @foreach ([...$drawerLinks, ['route' => 'account', 'label' => 'Account', 'active' => request()->routeIs('account')]] as $link)
                        <li><a href="{{ route($link['route']) }}" class="{{ $drawerLink($link['active']) }}" @if ($link['active']) aria-current="page" @endif>{{ $link['label'] }}@if (! empty($link['badge'])) <span class="rounded bg-brand-orange px-1.5 py-0.5 text-[0.58781rem] font-bold leading-none text-brand-navy" data-nav-badge>{{ $link['badge'] }}</span>@endif</a></li>
                    @endforeach
                </ul>
            </nav>
    </div>
</header>
