{{-- Every top-level category. The no-JavaScript target of the Products menu. --}}
<x-layouts.storefront title="Products" description="Browse personal protective equipment by category. All prices exclude VAT." :canonical="route('shop')">
    <x-ui.section-heading title="Products" tag="h1">Choose a category, or search by name, brand or safety class.</x-ui.section-heading>

    <x-storefront.category-grid class="mt-8" />
</x-layouts.storefront>
