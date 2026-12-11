{{--
    Custom 404 page. Laravel renders this for any 404 (an unknown route, or an abort(404) from
    ResolveProductSlug, ResolveCategoryPath or ResolveBrandSlugs) instead of its default page.
    The header above already has the search box; this adds a way back into the catalogue.
--}}
<x-layouts.storefront title="Page not found" :noindex="true">
    <div class="py-12 text-center" data-404>
        <x-ui.section-heading title="We can't find that page" tag="h1" :center="true">
            The page you were looking for has moved or no longer exists. Try a search above, or choose a category below.
        </x-ui.section-heading>

        <x-ui.button :href="route('shop')" class="mt-6">Browse all products</x-ui.button>
    </div>

    <x-storefront.category-grid class="mt-4" />
</x-layouts.storefront>
