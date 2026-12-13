{{-- Every top-level category. The no-JavaScript target of the Products menu. --}}
<x-layouts.storefront title="Buy Safety Footwear, Workwear & PPE" description="Browse safety footwear, workwear, gloves, head protection and PPE by category. Trade prices exclude VAT, with fast UK and EU delivery." :canonical="route('shop')">
    <x-ui.section-heading title="Products" tag="h1">Choose a category, or search by name, brand or safety class.</x-ui.section-heading>

    <x-storefront.category-grid class="mt-8" />
</x-layouts.storefront>
