{{--
    Custom 410 page, for a product or brand that was removed for good (App\Domain\Seo\GoneUrls, config/seo.php `gone`).
    Search engines treat 410 as a permanent removal, so these addresses drop out of results sooner than a 404.
--}}
<x-layouts.storefront title="No longer available" :error="true">
    <div class="py-12 text-center" data-410>
        <x-ui.section-heading title="This page is no longer available" tag="h1" :center="true">
            We no longer stock this product or brand. Try a search above, or choose a category below.
        </x-ui.section-heading>

        <x-ui.button :href="route('shop')" class="mt-6">Browse all products</x-ui.button>
    </div>

    <x-storefront.category-grid class="mt-4" />
</x-layouts.storefront>
