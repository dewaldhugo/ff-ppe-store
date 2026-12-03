<?php

declare(strict_types=1);

namespace App\Admin\Resources;

use App\Admin\Resources\CustomerPriceResource\Pages\CreateCustomerPrice;
use App\Admin\Resources\CustomerPriceResource\Pages\EditCustomerPrice;
use App\Admin\Resources\CustomerPriceResource\Pages\ListCustomerPrices;
use App\Models\CustomerProductPrice;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Facades\Filament;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Callout;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\Rules\Unique;
use Lunar\Models\Currency;
use Lunar\Models\Customer;
use Lunar\Models\Price;
use Lunar\Models\Product;
use Lunar\Models\ProductVariant;

/**
 * Client prices in the admin: a price agreed for one customer on one product, which replaces the listing price of every variant of
 * the product for that customer (higher or lower), ex VAT. The page shows the current listing price beside the input for reference.
 * What a customer sees and is charged is worked out by App\Domain\Pricing\CustomerPrices. Admins only: it changes what customers pay.
 */
final class CustomerPriceResource extends Resource
{
    protected static ?string $model = CustomerProductPrice::class;

    protected static ?string $slug = 'client-prices';

    protected static ?string $modelLabel = 'client price';

    protected static ?string $pluralModelLabel = 'client prices';

    protected static ?int $navigationSort = 3;

    public static function getNavigationIcon(): ?string
    {
        return 'heroicon-o-currency-pound';
    }

    public static function getNavigationGroup(): ?string
    {
        return __('lunarpanel::global.sections.sales');
    }

    public static function canViewAny(): bool
    {
        return Filament::auth()->user()?->admin === true;
    }

    public static function canCreate(): bool
    {
        return self::canViewAny();
    }

    public static function canEdit($record): bool
    {
        return self::canViewAny();
    }

    public static function canDelete($record): bool
    {
        return self::canViewAny();
    }

    public static function canDeleteAny(): bool
    {
        return self::canViewAny();
    }

    public static function productName(Product $product): string
    {
        return (string) $product->translateAttribute('name');
    }

    public static function customerName(Customer $customer): string
    {
        $person = trim($customer->first_name.' '.$customer->last_name);

        return filled($customer->company_name) ? $customer->company_name.' ('.$person.')' : $person;
    }

    /**
     * The listing price of a product, ex VAT, for reference: one price, or the lowest to the highest when its variants differ.
     * Null while no variant has a price.
     */
    public static function listingPrice(?int $productId): ?string
    {
        if ($productId === null) {
            return null;
        }

        $variantIds = ProductVariant::query()->where('product_id', $productId)->pluck('id');

        $prices = Price::query()
            ->where('priceable_type', (new ProductVariant)->getMorphClass())
            ->whereIn('priceable_id', $variantIds)
            ->where('currency_id', Currency::getDefault()->id)
            ->where('min_quantity', 1)
            ->pluck('price')
            ->map(fn ($price): int => (int) (is_object($price) ? $price->value : $price));

        if ($prices->isEmpty()) {
            return null;
        }

        $low = self::pounds($prices->min());
        $high = self::pounds($prices->max());

        return $low === $high ? $low : $low.' to '.$high;
    }

    public static function pounds(int $pence): string
    {
        return '£'.number_format($pence / 100, 2);
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Select::make('product_id')
                ->label('Product')
                ->required()
                ->searchable()
                ->live()
                ->getSearchResultsUsing(fn (string $search): array => Product::query()
                    ->where('attribute_data->name->value->en', 'like', '%'.$search.'%')
                    ->orderBy('id')
                    ->limit(30)
                    ->get()
                    ->mapWithKeys(fn (Product $product): array => [$product->id => self::productName($product)])
                    ->all())
                ->getOptionLabelUsing(fn (mixed $value): ?string => ($product = Product::query()->find($value)) === null ? null : self::productName($product))
                ->helperText('Type part of the name. The agreed price is used for every colour and size of the product.'),
            Select::make('customer_id')
                ->label('Customer')
                ->required()
                ->searchable()
                ->getSearchResultsUsing(fn (string $search): array => Customer::query()
                    ->where(fn (Builder $query) => $query
                        ->where('company_name', 'like', '%'.$search.'%')
                        ->orWhere('first_name', 'like', '%'.$search.'%')
                        ->orWhere('last_name', 'like', '%'.$search.'%'))
                    ->orderBy('company_name')
                    ->limit(30)
                    ->get()
                    ->mapWithKeys(fn (Customer $customer): array => [$customer->id => self::customerName($customer)])
                    ->all())
                ->getOptionLabelUsing(fn (mixed $value): ?string => ($customer = Customer::query()->find($value)) === null ? null : self::customerName($customer))
                ->unique(
                    table: 'customer_product_prices',
                    column: 'customer_id',
                    ignoreRecord: true,
                    modifyRuleUsing: fn (Unique $rule, Get $get): Unique => $rule->where('product_id', $get('product_id')),
                )
                ->validationMessages(['unique' => 'This customer already has a price for that product. Edit the existing one.'])
                ->helperText('Type part of a company or contact name.'),
            // The left column: the current listing price for reference on a blue background, with the new price input under it.
            Grid::make(['default' => 1, 'md' => 2])->schema([
                Group::make([
                    Callout::make(function (Get $get): string {
                        $listing = self::listingPrice($get('product_id') !== null ? (int) $get('product_id') : null);

                        return $listing === null
                            ? 'Listing price: choose a product to see it.'
                            : 'Current listing price: '.$listing.' ex VAT';
                    })->info(),
                    TextInput::make('price')
                        ->label('Price for this customer')
                        ->required()
                        ->numeric()
                        ->minValue(0.01)
                        ->maxValue(100000)
                        ->step(0.01)
                        ->prefix('£')
                        ->suffix('ex VAT')
                        // Stored in pence like every price; the admin types pounds.
                        ->formatStateUsing(fn (mixed $state): ?string => $state === null ? null : number_format(((int) $state) / 100, 2, '.', ''))
                        ->dehydrateStateUsing(fn (mixed $state): int => (int) round(((float) $state) * 100))
                        ->helperText('Replaces the listing price for this customer, higher or lower. VAT is added at checkout as for any order.'),
                ]),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->with(['customer', 'product']))
            ->columns([
                TextColumn::make('customer')
                    ->label('Customer')
                    ->weight('bold')
                    ->getStateUsing(fn (CustomerProductPrice $row): string => $row->customer === null ? '(customer removed)' : self::customerName($row->customer))
                    ->searchable(query: fn (Builder $query, string $search): Builder => $query->whereHas('customer', fn (Builder $inner) => $inner
                        ->where('company_name', 'like', '%'.$search.'%')
                        ->orWhere('first_name', 'like', '%'.$search.'%')
                        ->orWhere('last_name', 'like', '%'.$search.'%'))),
                TextColumn::make('product')
                    ->label('Product')
                    ->getStateUsing(fn (CustomerProductPrice $row): string => $row->product === null ? '(product removed)' : self::productName($row->product))
                    ->searchable(query: fn (Builder $query, string $search): Builder => $query->whereHas('product', fn (Builder $inner) => $inner
                        ->where('attribute_data->name->value->en', 'like', '%'.$search.'%'))),
                TextColumn::make('listing')
                    ->label('Listing price')
                    ->getStateUsing(fn (CustomerProductPrice $row): string => (self::listingPrice($row->product_id) ?? 'none').' ex VAT'),
                TextColumn::make('price')
                    ->label('Client price')
                    ->weight('bold')
                    ->getStateUsing(fn (CustomerProductPrice $row): string => self::pounds($row->price).' ex VAT')
                    ->sortable(),
                TextColumn::make('updated_at')->label('Changed')->since()->sortable(),
            ])
            ->recordActions([EditAction::make(), DeleteAction::make()])
            ->emptyStateHeading('No client prices yet')
            ->emptyStateDescription('Add a product, a customer and the price agreed with them. Everyone else keeps paying the listing price.');
    }

    public static function getPages(): array
    {
        return [
            'index' => ListCustomerPrices::route('/'),
            'create' => CreateCustomerPrice::route('/create'),
            'edit' => EditCustomerPrice::route('/{record}/edit'),
        ];
    }
}
