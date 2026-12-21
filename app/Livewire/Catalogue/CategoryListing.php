<?php

declare(strict_types=1);

namespace App\Livewire\Catalogue;

use App\Domain\Catalogue\Features\FeatureLabels;
use App\Domain\Catalogue\Options\ColourSwatch;
use App\Domain\Catalogue\Search\CatalogueSearch;
use App\Domain\Catalogue\Search\FacetValue;
use App\Domain\Catalogue\Search\ListingQuery;
use App\Domain\Catalogue\Search\ListingSort;
use App\Domain\Catalogue\Seo\BreadcrumbStructuredData;
use App\Domain\Catalogue\Seo\ItemListStructuredData;
use App\Domain\Catalogue\Urls\CategoryUrl;
use App\Domain\Pricing\PriceDisplay;
use App\Domain\Seo\ListingMeta;
use App\Http\Middleware\ResolveBrandSlugs;
use App\Support\MetaText;
use App\Support\PlainText;
use Illuminate\Contracts\View\View;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;
use Lunar\Models\Collection;
use Lunar\Models\Product;
use Lunar\Models\ProductOptionValue;

/**
 * Category listing (/shop/{path}) and search results (/search).
 *
 * All filter state lives in the query string, so a filtered listing can be
 * shared, bookmarked and indexed. Products and facet counts come from
 * CatalogueSearch only; Eloquent is used just to load the products on the
 * current page for display.
 */
final class CategoryListing extends Component
{
    #[Locked]
    public ?int $collectionId = null;

    /**
     * Set on /brands/{slugs} only: the URL slugs, the Lunar brand names the
     * listing is limited to, and the page heading.
     *
     * @var list<string>
     */
    #[Locked]
    public array $brandSlugs = [];

    /** @var ?list<string> */
    #[Locked]
    public ?array $brandScope = null;

    #[Locked]
    public string $brandHeading = '';

    #[Url(except: '')]
    public string $q = '';

    /** @var list<string> */
    #[Url]
    public array $brand = [];

    /** @var list<string> */
    #[Url]
    public array $safety_class = [];

    /** @var list<string> */
    #[Url]
    public array $features = [];

    /** @var list<string> */
    #[Url]
    public array $size = [];

    /** @var list<string> */
    #[Url]
    public array $colour = [];

    /** @var list<string> */
    #[Url]
    public array $gender = [];

    /** @var list<string> */
    #[Url]
    public array $industry = [];

    #[Url(except: '')]
    public string $price_min = '';

    #[Url(except: '')]
    public string $price_max = '';

    #[Url(except: false)]
    public bool $in_stock = false;

    #[Url(except: 'relevance')]
    public string $sort = 'relevance';

    #[Url(except: 1)]
    public int $page = 1;

    /**
     * Picked once when the listing opens: the seed of this visit's random product order (ShuffledOrder). Not in
     * the address, so a fresh visit always gets a new order, and locked so it cannot be set from the browser.
     */
    #[Locked]
    public int $shuffleSeed = 0;

    /**
     * The ResolveCategoryPath middleware has already matched the URL path to a
     * collection (or redirected, or answered 404) and passes its id in. The
     * search page has none.
     *
     * On a brand page ResolveBrandSlugs has resolved the brands and left them
     * in a request attribute. They are not route parameters on purpose:
     * Livewire also passes route parameters to mount() by position, so any
     * extra mount() argument would shift collectionId on every listing.
     */
    public function mount(?int $collectionId = null): void
    {
        $this->collectionId = $collectionId;
        $this->shuffleSeed = random_int(1, 2147483647);

        $brands = request()->attributes->get(ResolveBrandSlugs::ATTRIBUTE);

        if (is_array($brands)) {
            $this->brandSlugs = $brands['slugs'];
            $this->brandScope = $brands['scope'];
            $this->brandHeading = $brands['heading'];
        }
    }

    /**
     * Any change other than paging starts again from the first page.
     */
    public function updated(string $property): void
    {
        if ($property !== 'page') {
            $this->page = 1;
        }
    }

    public function clearFilters(): void
    {
        $this->reset(['brand', 'safety_class', 'features', 'size', 'colour', 'gender', 'industry', 'price_min', 'price_max', 'in_stock', 'page']);
    }

    /**
     * Take one selected value out of a facet (the × on an active filter chip).
     */
    public function removeFilter(string $facet, string $value): void
    {
        if (! in_array($facet, ['brand', 'safety_class', 'features', 'size', 'colour', 'gender', 'industry'], true)) {
            return;
        }

        $this->{$facet} = array_values(array_diff($this->{$facet}, [$value]));
        $this->page = 1;
    }

    public function removePriceRange(): void
    {
        $this->reset(['price_min', 'price_max', 'page']);
    }

    public function removeInStockOnly(): void
    {
        $this->reset(['in_stock', 'page']);
    }

    public function goToPage(int $page): void
    {
        $this->page = max(1, $page);
    }

    public function render(
        CatalogueSearch $search,
        PriceDisplay $priceDisplay,
        CategoryUrl $categoryUrl,
        BreadcrumbStructuredData $breadcrumbStructuredData,
        ItemListStructuredData $itemListStructuredData,
        ListingMeta $listingMeta,
    ): View {
        $showPrices = $priceDisplay->visible();

        // Guests must not be able to learn prices by filtering or sorting on them,
        // whether through the URL or a later Livewire update. Render runs after both.
        if (! $showPrices) {
            $this->dropPriceState();
        }

        $query = ListingQuery::fromArray($this->state(), $this->collectionId, $this->brandScope);
        $result = $search->search($query);

        // A page past the last one has nothing on it. Served as 200 it would be an empty page with its own canonical,
        // a soft 404 for search engines to index, so a real page request for it is a 404. (A Livewire update is
        // the visitor's own click, so it is left alone.)
        abort_if($this->page > $result->lastPage && $this->isPageRequest(), 404);

        $collection = $this->collectionId === null ? null : Collection::query()->find($this->collectionId);

        $heading = match (true) {
            $collection !== null => (string) $collection->translateAttribute('name'),
            $this->brandSlugs !== [] => $this->brandHeading,
            $query->term !== '' => 'Search results for "'.$query->term.'"',
            default => 'All products',
        };

        // A listing narrowed to industries says so: "Safety Boots for Construction". The other filters are the chips under it.
        if ($query->selected('industry') !== []) {
            $heading .= ' for '.$this->readableList($query->selected('industry'));
        }

        $facetGroups = $this->facetGroups($result->facets);
        $crumbs = $this->breadcrumbs($collection, $categoryUrl);
        $canonical = $this->canonical($collection, $categoryUrl);
        $products = $this->products($result->productIds);

        // Filtered, searched or paged past the first page: not the page search engines are meant to land on, so it
        // carries no ItemList. Its robots directive is not decided here (App\Domain\Seo\SeoRobots); a filtered or
        // sorted URL points its canonical at the unfiltered listing instead.
        $hasFilters = $query->facets !== [] || $query->hasPriceRange() || $query->inStockOnly;
        $thin = $hasFilters || $query->term !== '' || $this->page > 1;

        $title = $this->page > 1 ? $heading.' - Page '.$this->page : $heading;
        $description = $this->metaDescription($heading, $query->term);

        // The canonical, unfiltered page of a category or brand is the one meant to rank, so it gets the keyword-led
        // title and description (config/seo.php, listing_meta). Filtered, searched and paged listings keep the plain heading.
        if (! $thin) {
            $meta = match (true) {
                $collection !== null => $listingMeta->forCategory($collection),
                count($this->brandSlugs) === 1 && $this->brandHeading !== '' => $listingMeta->forBrand($this->brandHeading),
                default => null,
            };

            if ($meta !== null) {
                $title = $meta['title'];
                $description = $meta['description'];
            }
        }

        // The intro staff wrote for the category is the best description of it, so on the same unfiltered page it
        // replaces the one above (whole sentences from its start, up to the 160 characters a snippet shows).
        $intro = $thin || $collection === null ? [] : $this->introParagraphs($collection);

        if ($intro !== []) {
            $description = MetaText::sentences(implode(' ', $intro), 160);
        }

        $head = '<script type="application/ld+json">'
            .$breadcrumbStructuredData->toJson([...$crumbs, ['name' => $heading, 'url' => null]], $canonical)
            .'</script>';

        // The product index is only worth stating on the canonical, unfiltered page: a filtered
        // or paged listing is not the page search engines are meant to land on.
        if (! $thin) {
            $head .= '<script type="application/ld+json">'
                .$itemListStructuredData->toJson($products, $canonical)
                .'</script>';
        }

        return view('livewire.catalogue.category-listing', [
            'heading' => $heading,
            'breadcrumbs' => $crumbs,
            'result' => $result,
            'products' => $products,
            'showPrices' => $showPrices,
            'sorts' => array_values(array_filter(
                ListingSort::cases(),
                fn (ListingSort $sort): bool => $showPrices || ! $sort->isPriceSort(),
            )),
            'facetGroups' => $facetGroups,
            'activeFilters' => $this->activeFilters($facetGroups, $showPrices),
            'hasFilters' => $hasFilters,
            'intro' => $intro,
        ])->layout('components.layouts.storefront', [
            'title' => $title,
            'description' => MetaText::truncate($description, 160),
            'canonical' => $canonical,
            'head' => new HtmlString($head),
        ]);
    }

    /**
     * Whether this is the browser (or a crawler) asking for the listing's own URL, not a Livewire update or a test.
     */
    private function isPageRequest(): bool
    {
        $request = request();

        return $request->isMethod('GET')
            && ! $request->hasHeader('X-Livewire')
            && in_array($request->route()?->getName(), ['category', 'brands.show', 'search'], true);
    }

    /**
     * A description generated from the heading already shown: the category or brand name, or the
     * search term. Not invented copy, since the client has supplied none for individual categories yet.
     */
    private function metaDescription(string $heading, string $term): string
    {
        if ($term !== '') {
            return 'Search results for "'.$term.'" at Frontline Safety Gear.';
        }

        $subject = $heading === 'All products' ? 'the full range of personal protective equipment' : $heading;

        return 'Shop '.$subject.' at Frontline Safety Gear: certified PPE for UK businesses, with trade pricing and fast nationwide dispatch.';
    }

    /**
     * The intro text staff wrote for the category (its Description in the admin) as plain paragraphs, escaped by the view.
     * Shown on the unfiltered first page only, so the same words are not repeated on every filtered or later page.
     *
     * @return list<string>
     */
    private function introParagraphs(Collection $collection): array
    {
        $text = PlainText::from($collection->translateAttribute('description'));

        return $text === '' ? [] : array_values(array_filter(array_map('trim', preg_split('/\R+/', $text) ?: [])));
    }

    private function dropPriceState(): void
    {
        $this->price_min = '';
        $this->price_max = '';

        if (ListingSort::tryFrom($this->sort)?->isPriceSort() === true) {
            $this->sort = ListingSort::Relevance->value;
        }
    }

    /**
     * @return list<array{name: string, url: string}>
     */
    private function breadcrumbs(?Collection $collection, CategoryUrl $categoryUrl): array
    {
        if ($this->brandSlugs !== []) {
            return [['name' => 'Brands', 'url' => route('brands')]];
        }

        $crumbs = [];

        foreach ($collection?->ancestors ?? [] as $ancestor) {
            $url = $categoryUrl->for($ancestor);

            if ($url !== null) {
                $crumbs[] = ['name' => (string) $ancestor->translateAttribute('name'), 'url' => $url];
            }
        }

        return $crumbs;
    }

    /**
     * @return array<string, mixed>
     */
    private function state(): array
    {
        return [
            'q' => $this->q,
            'brand' => $this->brand,
            'safety_class' => $this->safety_class,
            'features' => $this->features,
            'size' => $this->size,
            'colour' => $this->colour,
            'gender' => $this->gender,
            'industry' => $this->industry,
            'price_min' => $this->price_min,
            'price_max' => $this->price_max,
            'in_stock' => $this->in_stock,
            'sort' => $this->sort,
            'page' => $this->page,
            'shuffle' => $this->shuffleSeed,
        ];
    }

    /**
     * A category's canonical is always the unfiltered category URL: filters and
     * sorting never create a new canonical page. Only `page` is kept, so page 2
     * points at itself (and never at page 1); `?page=1` is the plain URL.
     * Search keeps its filters in the canonical.
     */
    private function canonical(?Collection $collection, CategoryUrl $categoryUrl): string
    {
        // A brand page follows the category rule: filters never make a new canonical page.
        if ($this->brandSlugs !== []) {
            $url = route('brands.show', implode(',', $this->brandSlugs));

            return $this->page > 1 ? $url.'?page='.$this->page : $url;
        }

        if ($collection !== null) {
            $url = $categoryUrl->for($collection);

            if ($url !== null) {
                return $this->page > 1 ? $url.'?page='.$this->page : $url;
            }
        }

        $params = array_filter(
            $this->state(),
            fn (mixed $value): bool => $value !== '' && $value !== [] && $value !== false && $value !== 'relevance' && $value !== 1,
        );

        // The visit's shuffle seed is not part of the page's address.
        unset($params['shuffle']);

        foreach ($params as $key => $value) {
            if (is_array($value)) {
                sort($value);
                $params[$key] = $value;
            }
        }

        if (isset($params['in_stock'])) {
            $params['in_stock'] = 1;
        }

        return route('search', $params);
    }

    /**
     * @param  list<int>  $ids
     * @return list<Product>
     */
    private function products(array $ids): array
    {
        $products = Product::query()
            ->whereIn('id', $ids)
            ->with(['brand', 'defaultUrl', 'thumbnail', 'variants.prices', 'variants.values.option'])
            ->get()
            ->keyBy('id');

        $ordered = [];

        foreach ($ids as $id) {
            if (isset($products[$id])) {
                $ordered[] = $products[$id];
            }
        }

        return $ordered;
    }

    /**
     * Facets ready for the view: a title, the bound property, and for each
     * value a customer-facing label.
     *
     * @param  array<string, list<FacetValue>>  $facets
     * @return list<array{name: string, title: string, values: list<array{value: string, label: string, tooltip: ?string, hexes: list<string>, count: int, selected: bool}>}>
     */
    private function facetGroups(array $facets): array
    {
        // The order the filters are shown in: Industry first.
        $titles = [
            'industry' => 'Industry',
            'brand' => 'Brand',
            'safety_class' => 'Safety class',
            'features' => 'Features',
            'size' => 'UK size',
            'colour' => 'Colour',
            'gender' => 'Gender',
        ];

        $colours = $this->colours();
        $groups = [];

        foreach ($titles as $name => $title) {
            $values = [];

            foreach ($facets[$name] ?? [] as $value) {
                $values[] = [
                    'value' => $value->value,
                    'label' => match ($name) {
                        'features' => FeatureLabels::label($value->value),
                        'colour' => $colours[$value->value]['name'] ?? Str::headline($value->value),
                        default => $value->value,
                    },
                    'tooltip' => $name === 'features' ? FeatureLabels::tooltip($value->value) : null,
                    'hexes' => $name === 'colour'
                        ? ColourSwatch::hexes($colours[$value->value]['name'] ?? $value->value, $colours[$value->value]['hex'] ?? null)
                        : [],
                    'count' => $value->count,
                    'selected' => $value->selected,
                ];
            }

            if ($values !== []) {
                $groups[] = ['name' => $name, 'title' => $title, 'values' => $values];
            }
        }

        return $groups;
    }

    /**
     * "A", "A and B", "A, B and C".
     *
     * @param  list<string>  $items
     */
    private function readableList(array $items): string
    {
        return count($items) <= 1
            ? (string) ($items[0] ?? '')
            : implode(', ', array_slice($items, 0, -1)).' and '.$items[array_key_last($items)];
    }

    /**
     * The chips under the heading: every selected facet value, the price range and in stock only, each one removable.
     *
     * @param  list<array{name: string, title: string, values: list<array{value: string, label: string, selected: bool}>}>  $groups
     * @return list<array{kind: string, facet: string, value: string, title: string, label: string}>
     */
    private function activeFilters(array $groups, bool $showPrices): array
    {
        $chips = [];

        foreach ($groups as $group) {
            foreach ($group['values'] as $value) {
                if ($value['selected']) {
                    $chips[] = ['kind' => 'facet', 'facet' => $group['name'], 'value' => $value['value'], 'title' => $group['title'], 'label' => $value['label']];
                }
            }
        }

        if ($showPrices && ($this->price_min !== '' || $this->price_max !== '')) {
            $label = match (true) {
                $this->price_min !== '' && $this->price_max !== '' => '£'.$this->price_min.' to £'.$this->price_max,
                $this->price_min !== '' => 'From £'.$this->price_min,
                default => 'Up to £'.$this->price_max,
            };

            $chips[] = ['kind' => 'price', 'facet' => 'price', 'value' => '', 'title' => 'Price', 'label' => $label.' ex VAT'];
        }

        if ($this->in_stock) {
            $chips[] = ['kind' => 'stock', 'facet' => 'in_stock', 'value' => '', 'title' => 'Availability', 'label' => 'In stock only'];
        }

        return $chips;
    }

    /**
     * Colour names and hex values by the slug used in the search index.
     *
     * @return array<string, array{name: string, hex: ?string}>
     */
    private function colours(): array
    {
        $colours = [];

        $values = ProductOptionValue::query()
            ->whereHas('option', fn ($query) => $query->where('handle', 'colour'))
            ->get();

        foreach ($values as $value) {
            $name = (string) $value->translate('name');
            $colours[Str::slug($name)] = ['name' => $name, 'hex' => $value->meta['hex'] ?? null];
        }

        return $colours;
    }
}
