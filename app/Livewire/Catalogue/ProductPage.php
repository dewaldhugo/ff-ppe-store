<?php

declare(strict_types=1);

namespace App\Livewire\Catalogue;

use App\Domain\Cart\CartRejected;
use App\Domain\Cart\CustomerCart;
use App\Domain\Catalogue\Brands\ProductBrandLink;
use App\Domain\Catalogue\Display\FeatureHighlights;
use App\Domain\Catalogue\Display\KeyPoints;
use App\Domain\Catalogue\Display\ProductPictograms;
use App\Domain\Catalogue\Display\SafetyStandardPanel;
use App\Domain\Catalogue\Media\ProductMediaDefinitions;
use App\Domain\Catalogue\Media\VideoLink;
use App\Domain\Catalogue\Recent\RecentlyViewed;
use App\Domain\Catalogue\Related\RelatedProductIds;
use App\Domain\Catalogue\Seo\BreadcrumbStructuredData;
use App\Domain\Catalogue\Seo\OgImageComposer;
use App\Domain\Catalogue\Seo\ProductStructuredData;
use App\Domain\Catalogue\Urls\ProductBreadcrumbs;
use App\Domain\Catalogue\Variants\VariantSelection;
use App\Domain\Pricing\DisplayPrice;
use App\Domain\Pricing\PriceDisplay;
use App\Domain\Pricing\PriceVisibility;
use App\Models\ProductVideoLink;
use App\Support\CartCount;
use App\Support\MetaText;
use App\Support\PlainText;
use Illuminate\Contracts\View\View;
use Illuminate\Support\HtmlString;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;
use Lunar\Models\Product;
use Lunar\Models\ProductVariant;
use Lunar\Models\Url as LunarUrl;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

/**
 * Product detail page (/products/{slug}). The selection rules themselves live in
 * VariantSelection; this component only holds the customer's choices.
 */
final class ProductPage extends Component
{
    /** Show "Only N left" at or below this quantity. */
    private const int LOW_STOCK = 5;

    private const array SPECIFICATION = [
        'toecap' => 'Toecap',
        'midsole' => 'Midsole',
        'outsole' => 'Outsole',
        'upper' => 'Upper',
        'lining' => 'Lining',
        'cut' => 'Cut',
        'fastening' => 'Fastening',
    ];

    #[Locked]
    public int $productId;

    #[Locked]
    public string $slug;

    /** The chosen colour, kept in the query string (?colour=navy). */
    #[Url(except: '')]
    public string $colour = '';

    /**
     * Choices for the other options, by option handle.
     *
     * @var array<string, string>
     */
    public array $choices = [];

    /** Handle of the option the customer still has to choose, once they try to add to cart. */
    public ?string $missingOption = null;

    /**
     * The quantity as typed. Empty until the customer enters one: add to
     * cart stays disabled until then. A string, so a cleared field or a
     * stray character never breaks the page.
     */
    public string $quantity = '';

    public bool $added = false;

    /** How many went into the cart on the last add, for the confirmation. */
    public int $addedQuantity = 0;

    /** Why the cart refused the last add (stock, or the item was withdrawn). */
    public ?string $cartError = null;

    /**
     * Quantities typed into the quantity-per-size table, by the size's value key. A string
     * each, like $quantity, so a cleared field never breaks the page. Only the rows that were
     * added are cleared after a successful add; the rest are left as typed.
     *
     * @var array<string, string>
     */
    public array $sizeQuantities = [];

    /** Errors from the quantity-per-size table, by the size's value key. */
    public array $rowErrors = [];

    private ?Product $product = null;

    /**
     * Ids of the related products, chosen once on mount so choosing a colour or size does not search again.
     *
     * @var list<int>
     */
    #[Locked]
    public array $relatedIds = [];

    public function mount(string $slug, RelatedProductIds $relatedProducts, CustomerCart $customerCart, PriceVisibility $visibility): void
    {
        $url = LunarUrl::query()
            ->where('element_type', Product::morphName())
            ->where('slug', $slug)
            ->first();

        $product = $url === null ? null : Product::query()->find($url->element_id);

        abort_if($product === null || $product->status !== 'published', 404);

        $this->productId = $product->id;
        $this->slug = $slug;
        $this->relatedIds = $relatedProducts->for($product);

        app(RecentlyViewed::class)->record($product->id);

        $selection = $this->selection();
        $this->sync($selection);

        if ($visibility->visible()) {
            $this->prefillQuantities($selection, $customerCart);
        }
    }

    public function choose(string $handle, string $key, PriceVisibility $visibility, CustomerCart $customerCart): void
    {
        // Guests can look at the sizes but not pick one; colours stay selectable.
        if (! $visibility->visible() && str_ends_with($handle, '_size')) {
            return;
        }

        $selection = $this->selection()->select($handle, $key);

        $this->sync($selection);
        $this->missingOption = null;
        $this->added = false;
        $this->cartError = null;
        $this->rowErrors = [];

        if ($visibility->visible()) {
            $this->prefillQuantities($selection, $customerCart);
        }
    }

    public function updatedQuantity(): void
    {
        $this->added = false;
        $this->cartError = null;
    }

    public function updatedSizeQuantities(): void
    {
        $this->added = false;
        $this->cartError = null;
    }

    public function addToCart(PriceVisibility $visibility, CustomerCart $customerCart): void
    {
        $this->added = false;
        $this->cartError = null;
        $this->rowErrors = [];

        // Guests have no quantity fields or button; refuse a hand-made update too.
        if (! $visibility->visible()) {
            return;
        }

        $selection = $this->selection();
        $sizeHandle = $this->sizeOptionHandle($selection->options());

        if ($sizeHandle === null) {
            $this->addSingleVariantToCart($selection, $customerCart);

            return;
        }

        $this->addSizesToCart($selection, $sizeHandle, $customerCart);
    }

    /**
     * A product with no size option: one variant, one quantity.
     */
    private function addSingleVariantToCart(VariantSelection $selection, CustomerCart $customerCart): void
    {
        if (! $selection->isComplete()) {
            $this->missingOption = $selection->missing()[0];

            return;
        }

        $this->missingOption = null;

        if (! $selection->canAddToCart()) {
            return;
        }

        $quantity = $this->quantityValue();
        $variant = $selection->variant();

        if ($quantity === null || $variant === null || $quantity > $variant->stock) {
            return;
        }

        // Lunar validates the stock again, on the quantity already in the cart plus this one.
        try {
            $customerCart->add($variant, $quantity);
        } catch (CartRejected $rejected) {
            $this->cartError = $rejected->getMessage();

            return;
        }

        $this->added = true;
        $this->addedQuantity = $quantity;

        // The field keeps showing what is really in the cart now, not just what was typed.
        $this->quantity = (string) ($customerCart->quantitiesFor([$variant->id])[$variant->id] ?? $quantity);

        // The header badge listens for this.
        $this->dispatch('cart-updated', count: CartCount::get());
    }

    /**
     * A size option: the size itself is never chosen, so every other option (colour, if the
     * product has one) must already be, since the rows come from its matching variants. Each
     * row's typed quantity is set as that row's own cart line, replacing whatever was there
     * rather than adding to it, since the field already shows what is in the cart. A row that
     * fails (a bad quantity, more than its stock, or the cart itself refusing it) is reported
     * against that row, and the rest still go in.
     */
    private function addSizesToCart(VariantSelection $selection, string $sizeHandle, CustomerCart $customerCart): void
    {
        $missing = array_values(array_diff($selection->missing(), [$sizeHandle]));

        if ($missing !== []) {
            $this->missingOption = $missing[0];

            return;
        }

        $this->missingOption = null;

        $toAdd = [];

        foreach ($this->sizeRows($selection, $sizeHandle) as $row) {
            $raw = trim($this->sizeQuantities[$row['fieldKey']] ?? '');

            if ($raw === '') {
                continue;
            }

            if (! ctype_digit($raw) || strlen($raw) > 6 || (int) $raw < 1) {
                $this->rowErrors[$row['key']] = 'Enter a whole number, 1 or more.';

                continue;
            }

            $quantity = (int) $raw;

            // Its input is disabled in the page, but a hand-made update could still reach here.
            if ($row['stock'] <= 0) {
                $this->rowErrors[$row['key']] = 'Out of stock.';

                continue;
            }

            if ($quantity > $row['stock']) {
                $this->rowErrors[$row['key']] = "Only {$row['stock']} available in this size.";

                continue;
            }

            $toAdd[$row['key']] = ['variant' => $row['variant'], 'quantity' => $quantity, 'fieldKey' => $row['fieldKey']];
        }

        if ($toAdd === []) {
            if ($this->rowErrors === []) {
                $this->cartError = 'Enter a quantity for at least one size.';
            }

            return;
        }

        $addedTotal = 0;

        foreach ($toAdd as $key => $entry) {
            // Lunar validates the stock again, against the new total this sets the line to.
            try {
                $customerCart->set($entry['variant'], $entry['quantity']);
            } catch (CartRejected $rejected) {
                $this->rowErrors[$key] = $rejected->getMessage();

                continue;
            }

            $addedTotal += $entry['quantity'];
            // The field keeps showing what is really in the cart now, not just what was typed.
            $this->sizeQuantities[$entry['fieldKey']] = (string) $entry['quantity'];
        }

        if ($addedTotal > 0) {
            $this->added = true;
            $this->addedQuantity = $addedTotal;

            // The header badge listens for this.
            $this->dispatch('cart-updated', count: CartCount::get());
        }
    }

    /**
     * The size option's handle (whichever option's handle ends in `_size`), when the product has one.
     *
     * @param  list<array{handle: string}>  $options
     */
    private function sizeOptionHandle(array $options): ?string
    {
        foreach ($options as $option) {
            if (str_ends_with($option['handle'], '_size')) {
                return $option['handle'];
            }
        }

        return null;
    }

    /**
     * One row per size the current selection's matching variants have (every size of the
     * chosen colour, or every size the product has when it has no colour option), in the size
     * option's own order.
     *
     * @param  array<int, int>  $inCartByVariant  Current cart quantity by variant id (CustomerCart::quantitiesFor).
     * @return list<array{key: string, fieldKey: string, name: string, euSize: ?string, stock: int, inCart: int, variant: ProductVariant}>
     */
    private function sizeRows(VariantSelection $selection, string $handle, array $inCartByVariant = []): array
    {
        $rows = [];

        foreach ($selection->matchingVariants() as $variant) {
            $value = $variant->values->firstWhere('option.handle', $handle);

            if ($value === null) {
                continue;
            }

            $name = (string) $value->translate('name');
            $key = VariantSelection::key($handle, $name);
            $eu = $variant->attr('eu_size');

            $rows[$key] = [
                'key' => $key,
                // A half size's key has a dot in it ("10.5"), which Livewire's wire:model would
                // read as a nested path (sizeQuantities.10.5 -> ['10']['5']) rather than one
                // key: this is the same array under a dot-free name, for wire:model only.
                'fieldKey' => str_replace('.', '_', $key),
                'name' => $name,
                'euSize' => blank($eu) ? null : (string) $eu,
                'stock' => (int) $variant->stock,
                'inCart' => $inCartByVariant[$variant->id] ?? 0,
                'variant' => $variant,
                'position' => (float) ($value->meta?->toArray()['sort'] ?? $value->position ?? 0),
            ];
        }

        uasort($rows, fn (array $a, array $b): int => $a['position'] <=> $b['position']);

        return array_values($rows);
    }

    /**
     * Every colour's own size rows, precomputed so picking a colour in the page shows its
     * table straight away, with no round trip to the server first.
     *
     * @param  list<array{key: string}>  $colourValues
     * @param  array<int, int>  $inCartByVariant
     * @return array<string, list<array{key: string, name: string, euSize: ?string, stock: int, inCart: int, variant: ProductVariant}>>
     */
    private function sizeRowsByColour(Product $product, array $colourValues, string $sizeHandle, array $inCartByVariant): array
    {
        $byColour = [];

        foreach ($colourValues as $value) {
            $selection = VariantSelection::forProduct($product, [
                'colour' => $value['key'],
                ...$this->choices,
            ]);

            $byColour[$value['key']] = $this->sizeRows($selection, $sizeHandle, $inCartByVariant);
        }

        return $byColour;
    }

    /**
     * Fills the quantity fields from what is already in the customer's cart for the current
     * selection, so the form shows what is really there instead of starting empty: on first
     * load, and again after a colour switch. The fields are flat, by size key only (not
     * colour-scoped), so a row with nothing in the cart for the new colour is unset rather than
     * left showing a previous colour's figure for the same size.
     */
    private function prefillQuantities(VariantSelection $selection, CustomerCart $customerCart): void
    {
        $sizeHandle = $this->sizeOptionHandle($selection->options());
        $inCart = $customerCart->quantitiesFor($this->product()->variants->pluck('id')->all());

        if ($sizeHandle === null) {
            $variant = $selection->variant();
            $quantity = $variant !== null ? ($inCart[$variant->id] ?? 0) : 0;
            $this->quantity = $quantity > 0 ? (string) $quantity : '';

            return;
        }

        foreach ($this->sizeRows($selection, $sizeHandle) as $row) {
            $quantity = $inCart[$row['variant']->id] ?? 0;

            if ($quantity > 0) {
                $this->sizeQuantities[$row['fieldKey']] = (string) $quantity;
            } else {
                unset($this->sizeQuantities[$row['fieldKey']]);
            }
        }
    }

    /**
     * A representative product photo for each colour value: the first image tagged with that
     * colour. Null when the product has no photo for it, so the picker falls back to the swatch.
     *
     * @param  list<array{key: string, name: string}>  $colourValues
     * @return array<string, ?string>
     */
    private function colourThumbnails(Product $product, array $colourValues): array
    {
        $all = $product->getMedia(config('lunar.media.collection'));
        $thumbnails = [];

        foreach ($colourValues as $value) {
            $match = $all->first(fn (Media $media): bool => $media->getCustomProperty('colour') === $value['name']);

            $thumbnails[$value['key']] = $match?->getUrl('thumb');
        }

        return $thumbnails;
    }

    public function render(
        PriceDisplay $priceDisplay,
        ProductStructuredData $structuredData,
        ProductBreadcrumbs $breadcrumbs,
        BreadcrumbStructuredData $breadcrumbStructuredData,
        CustomerCart $customerCart,
    ): View {
        $product = $this->product();
        $selection = $this->selection();
        $options = $selection->options();
        $sizeHandle = $this->sizeOptionHandle($options);
        // A product with a size option never resolves to a single variant: its rows come from
        // matchingVariants() instead, scoped to whatever else (colour) is chosen.
        $variant = $sizeHandle === null ? $selection->variant() : null;
        $colourOption = collect($options)->firstWhere('handle', 'colour');
        $canonical = route('product', $this->slug);
        $crumbs = $breadcrumbs->for($product);
        $images = $this->images($product, $selection);

        $inCartByVariant = $customerCart->quantitiesFor($product->variants->pluck('id')->all());

        return view('livewire.catalogue.product-page', [
            'product' => $product,
            'brand' => $this->brandLink($product),
            'breadcrumbs' => $crumbs,
            'selection' => $selection,
            'options' => $options,
            'variant' => $variant,
            'images' => $images,
            'price' => $this->price($priceDisplay, $selection, $variant),
            'showPrices' => $priceDisplay->visible(),
            'pricesVary' => $variant === null && $this->pricesVary($priceDisplay, $selection),
            'stockMessage' => $this->stockMessage($selection, $variant),
            'sizeHandle' => $sizeHandle,
            'sizeRows' => $sizeHandle === null ? [] : $this->sizeRows($selection, $sizeHandle, $inCartByVariant),
            // Only when there is an actual choice of colour: a single, fixed colour has nothing to preload.
            'sizeRowsByColour' => $sizeHandle === null || $colourOption === null || $colourOption['fixed']
                ? [] : $this->sizeRowsByColour($product, $colourOption['values'], $sizeHandle, $inCartByVariant),
            'selectedColourKey' => $colourOption['selected'] ?? null,
            // Every variant of this product currently in the customer's cart, whatever its colour or
            // size: shown so the confirmation holds across colours, sizes and a page refresh, not just
            // the row just submitted.
            'inCartTotal' => array_sum($inCartByVariant),
            'colourThumbnails' => $colourOption === null ? [] : $this->colourThumbnails($product, $colourOption['values']),
            'rowErrors' => $this->rowErrors,
            // The fallback for a product with no size option: enabled only once the variant is
            // chosen, in stock, and a quantity it can cover has been entered. A size-table
            // product's button is a plain submit: its own rows carry the validation.
            'canAdd' => $sizeHandle !== null || ($variant !== null && $variant->stock > 0
                && $this->quantityValue() !== null && $this->quantityValue() <= $variant->stock),
            'quantityError' => $sizeHandle === null ? $this->quantityError($variant) : null,
            'maxQuantity' => $sizeHandle === null && $variant !== null && $variant->stock > 0 ? $variant->stock : null,
            'lowStock' => $sizeHandle === null && $variant !== null && $variant->stock > 0 && $variant->stock <= self::LOW_STOCK,
            'specification' => $this->specification($product),
            'safetyStandard' => app(SafetyStandardPanel::class)->for($product),
            'keyPoints' => app(KeyPoints::class)->for($product),
            'industries' => array_values(array_filter(array_map(fn (mixed $industry): string => trim((string) $industry), (array) $product->attr('industries')), filled(...))),
            'pictograms' => app(ProductPictograms::class)->for($product),
            'featureTiles' => app(FeatureHighlights::class)->for($product),
            'productSheet' => $this->productSheet($product, $selection),
            'paragraphs' => preg_split('/\R{2,}|\R/', PlainText::from($product->translateAttribute('description')), flags: PREG_SPLIT_NO_EMPTY) ?: [],
            'videoUrl' => $this->videoUrl($product),
            'vendorVideoFile' => $this->vendorVideoFile($product),
            'uploadedVideos' => $this->uploadedVideos($product),
            'linkedVideos' => $this->linkedVideos($product),
            'related' => $this->related(),
            'missingPrompt' => $this->missingOption === null ? null : $selection->promptFor($this->missingOption),
        ])->layout('components.layouts.storefront', [
            'title' => $this->pageTitle($product),
            'description' => $this->metaDescription($product),
            'canonical' => $canonical,
            'ogType' => 'product',
            'ogImage' => app(OgImageComposer::class)->urlFor($product) ?? ($images === [] ? null : $images[0]->getUrl('large')),
            'head' => new HtmlString(
                '<script type="application/ld+json">'.$structuredData->toJson($product, $canonical).'</script>'
                .'<script type="application/ld+json">'.$breadcrumbStructuredData->toJson($crumbs, $canonical).'</script>'
            ),
        ]);
    }

    /**
     * The brand's name, logo and page for the top of the product info.
     *
     * @return ?array{name: string, slug: string, logoUrl: ?string}
     */
    private function brandLink(Product $product): ?array
    {
        return app(ProductBrandLink::class)->for($product);
    }

    /**
     * Brand, name and descriptive title, without repeating the name when
     * the title already contains it. Capped so a long vendor title plus
     * brand never produces an absurdly long <title> tag.
     */
    private function pageTitle(Product $product): string
    {
        $name = (string) $product->translateAttribute('name');
        $title = (string) $product->translateAttribute('title');

        $parts = [
            $product->brand?->name,
            $title !== '' && str_contains(mb_strtolower($title), mb_strtolower($name)) ? $title : trim($name.' '.$title),
        ];

        return MetaText::truncate(implode(' ', array_filter($parts)), 70);
    }

    /**
     * The short description, capped to a sensible meta description length. Null
     * when the product has none, rather than padding it with invented copy.
     */
    private function metaDescription(Product $product): ?string
    {
        $description = PlainText::from($product->translateAttribute('short_description'));

        return $description === '' ? null : MetaText::truncate($description, 160);
    }

    private function product(): Product
    {
        return $this->product ??= Product::query()
            ->with([
                'brand',
                'media',
                'variants.values.option',
                'variants.prices',
            ])
            ->findOrFail($this->productId);
    }

    private function selection(): VariantSelection
    {
        return VariantSelection::forProduct($this->product(), [
            'colour' => $this->colour === '' ? null : $this->colour,
            ...$this->choices,
        ]);
    }

    /**
     * Copy the selection's state back to the component, so choices that
     * were dropped or made automatically are reflected in the page and URL.
     */
    private function sync(VariantSelection $selection): void
    {
        $selected = $selection->selected();

        $this->colour = $selected['colour'] ?? '';
        unset($selected['colour']);
        $this->choices = $selected;
    }

    /**
     * The selected colour's images, or every image when the product has no
     * colour option or no image for that colour.
     *
     * @return list<Media>
     */
    private function images(Product $product, VariantSelection $selection): array
    {
        $all = $product->getMedia(config('lunar.media.collection'));
        $colourName = $selection->selectedName('colour');

        if ($colourName !== null) {
            $matching = $all->filter(fn ($media): bool => $media->getCustomProperty('colour') === $colourName);

            if ($matching->isNotEmpty()) {
                return $matching->values()->all();
            }
        }

        return $all->values()->all();
    }

    /**
     * The English product sheet (a PDF in the product's `documents` collection, custom properties `type` = product_sheet and
     * `colour`) for the selected colour; else one that names no colour; else, with no colour selected, the first. Null when
     * there is none, so most products show no link (docs/data-contract.md, Media).
     *
     * @return ?array{url: string, colour: ?string}
     */
    private function productSheet(Product $product, VariantSelection $selection): ?array
    {
        $sheets = $product->getMedia(ProductMediaDefinitions::DOCUMENTS)
            ->filter(fn (Media $media): bool => $media->getCustomProperty('type') === 'product_sheet');

        $colour = $selection->selectedName('colour');

        $sheet = $sheets->first(fn (Media $media): bool => $colour !== null && $media->getCustomProperty('colour') === $colour)
            ?? $sheets->first(fn (Media $media): bool => blank($media->getCustomProperty('colour')))
            ?? ($colour === null ? $sheets->first() : null);

        return $sheet === null ? null : ['url' => $sheet->getUrl(), 'colour' => $sheet->getCustomProperty('colour') ?: null];
    }

    private function price(PriceDisplay $priceDisplay, VariantSelection $selection, ?ProductVariant $variant): ?DisplayPrice
    {
        if (! $priceDisplay->visible()) {
            return null;
        }

        if ($variant !== null) {
            return $priceDisplay->forVariant($variant);
        }

        $lowest = null;

        foreach ($selection->matchingVariants() as $candidate) {
            if ($candidate->prices->isEmpty()) {
                continue;
            }

            $price = $priceDisplay->forVariant($candidate);

            if ($lowest === null || $price->price->value < $lowest->price->value) {
                $lowest = $price;
            }
        }

        return $lowest;
    }

    /** Whether the matching variants show different prices to this visitor (a price agreed for the customer is one price for all). */
    private function pricesVary(PriceDisplay $priceDisplay, VariantSelection $selection): bool
    {
        return $priceDisplay->varies($selection->matchingVariants());
    }

    /**
     * The quantity as a whole number of at least 1, or null when the field
     * is empty or holds anything else.
     */
    private function quantityValue(): ?int
    {
        $quantity = trim($this->quantity);

        if (! ctype_digit($quantity) || strlen($quantity) > 6) {
            return null;
        }

        return (int) $quantity >= 1 ? (int) $quantity : null;
    }

    /**
     * Shown under the field once something has been typed that cannot be
     * ordered. An untouched, empty field is not an error.
     */
    private function quantityError(?ProductVariant $variant): ?string
    {
        if (trim($this->quantity) === '') {
            return null;
        }

        $quantity = $this->quantityValue();

        if ($quantity === null) {
            return 'Enter a whole number, 1 or more.';
        }

        if ($variant !== null && $variant->stock > 0 && $quantity > $variant->stock) {
            return "Only {$variant->stock} available in this size.";
        }

        return null;
    }

    private function stockMessage(VariantSelection $selection, ?ProductVariant $variant): string
    {
        if ($variant !== null) {
            return match (true) {
                $variant->stock <= 0 => 'Out of stock',
                $variant->stock <= self::LOW_STOCK => "Only {$variant->stock} left",
                default => 'In stock',
            };
        }

        foreach ($selection->matchingVariants() as $candidate) {
            if ($candidate->stock > 0) {
                return 'In stock';
            }
        }

        return 'Out of stock';
    }

    /**
     * @return list<array{label: string, values: list<array{text: string, tooltip: ?string}>}>
     */
    private function specification(Product $product): array
    {
        $rows = [];

        foreach (self::SPECIFICATION as $handle => $label) {
            $raw = $product->attr($handle);
            $items = array_values(array_filter(is_array($raw) ? $raw : [$raw], filled(...)));

            if ($items === []) {
                continue;
            }

            $rows[] = [
                'label' => $label,
                'values' => array_map(fn (mixed $item): array => ['text' => (string) $item, 'tooltip' => null], $items),
            ];
        }

        return $rows;
    }

    /**
     * Only YouTube embed URLs are put in an iframe.
     */
    private function videoUrl(Product $product): ?string
    {
        $url = (string) $product->attr('video_url');

        return preg_match('#^https://www\.youtube(-nocookie)?\.com/embed/[\w-]+$#', $url) === 1 ? $url : null;
    }

    /**
     * The vendor's own video when it is a direct https link to an MP4 or WebM file (Blackrock's): shown in a player, never copied.
     *
     * @return ?array{src: string, type: string}
     */
    private function vendorVideoFile(Product $product): ?array
    {
        $video = VideoLink::parse((string) $product->attr('video_url'));

        return $video !== null && $video['kind'] === VideoLink::FILE
            ? ['src' => VideoLink::withPreviewFrame($video['src']), 'type' => (string) $video['type']]
            : null;
    }

    /**
     * The videos staff uploaded in the admin (media collection `videos`), in the order set there, to show under the vendor's video.
     *
     * @return list<array{url: string, type: string}>
     */
    private function uploadedVideos(Product $product): array
    {
        return $product->getMedia(ProductMediaDefinitions::VIDEOS)
            ->map(fn ($media): array => ['url' => VideoLink::withPreviewFrame($media->getUrl()), 'type' => (string) $media->mime_type])
            ->values()
            ->all();
    }

    /**
     * The videos staff added by web address (ProductVideoLink), in the order set in the admin, after the uploaded ones. An address
     * that is not a YouTube, Vimeo or MP4 or WebM link (VideoLink) is left out, whatever was saved.
     *
     * @return list<array{kind: 'frame'|'file', src: string, type: ?string}>
     */
    private function linkedVideos(Product $product): array
    {
        return $product->videoLinks
            ->map(fn (ProductVideoLink $link): ?array => VideoLink::parse($link->url))
            ->filter()
            // A video file shows its frame one second in before it is played (a frame in a YouTube or Vimeo player is its own).
            ->map(fn (array $video): array => $video['kind'] === VideoLink::FILE ? [...$video, 'src' => VideoLink::withPreviewFrame($video['src'])] : $video)
            ->values()
            ->all();
    }

    /**
     * The related products chosen on mount (RelatedProductIds), loaded, published only, in the chosen order.
     *
     * @return list<Product>
     */
    private function related(): array
    {
        if ($this->relatedIds === []) {
            return [];
        }

        $products = Product::query()
            ->whereIn('id', $this->relatedIds)
            ->where('status', 'published')
            ->with(['brand', 'defaultUrl', 'thumbnail', 'variants.prices', 'variants.values.option'])
            ->get()
            ->keyBy('id');

        return collect($this->relatedIds)
            ->map(fn (int $id): ?Product => $products->get($id))
            ->filter()
            ->values()
            ->all();
    }
}
