<?php

declare(strict_types=1);

namespace App\Admin\Resources;

use App\Admin\Resources\ProductSeoMetaResource\Pages\ListProductSeoMeta;
use App\Models\ProductSeoMeta;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Lunar\Models\Product;

/**
 * The meta title and description generated for a product (admin: Catalog). App\Domain\Catalogue\Seo\ProductSeoMetaSync
 * creates one row per product the first time it has none, and flags it for review when the generated tags did not pass
 * the acceptability check (too short, cut for length, or no short description to draw from); it never touches a row
 * again after that. Staff write an override here; clearing both fields in the modal goes back to the generated tags.
 * App\Domain\Catalogue\Seo\ProductMetaTags is what the live product page reads.
 */
final class ProductSeoMetaResource extends Resource
{
    private const REASONS = [
        'title_too_long' => 'Title had to be cut for length',
        'title_too_short' => 'Title is very short',
        'no_description' => 'No short description to draw from',
    ];

    protected static ?string $model = ProductSeoMeta::class;

    protected static ?string $slug = 'seo-meta';

    protected static ?string $modelLabel = 'product SEO';

    protected static ?string $pluralModelLabel = 'product SEO';

    protected static ?int $navigationSort = 6;

    public static function getNavigationIcon(): ?string
    {
        return 'heroicon-o-document-magnifying-glass';
    }

    public static function getNavigationGroup(): ?string
    {
        return __('lunarpanel::global.sections.catalog');
    }

    public static function canViewAny(): bool
    {
        return Filament::auth()->user()?->can('catalog:manage-products') === true;
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canEdit($record): bool
    {
        return false;
    }

    public static function canDelete($record): bool
    {
        return false;
    }

    public static function canDeleteAny(): bool
    {
        return false;
    }

    public static function productName(?Product $product): string
    {
        return $product === null ? '(product removed)' : (string) $product->translateAttribute('name');
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('needs_review', 'desc')
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->with('product'))
            ->columns([
                TextColumn::make('product')
                    ->label('Product')
                    ->weight('bold')
                    ->getStateUsing(fn (ProductSeoMeta $row): string => self::productName($row->product))
                    ->searchable(query: fn (Builder $query, string $search): Builder => $query->whereHas(
                        'product',
                        fn (Builder $inner): Builder => $inner->where('attribute_data->name->value->en', 'like', '%'.$search.'%'),
                    )),
                TextColumn::make('title')
                    ->label('Title shown')
                    ->getStateUsing(fn (ProductSeoMeta $row): string => $row->meta_title ?? $row->generated_title)
                    ->description(fn (ProductSeoMeta $row): ?string => $row->meta_title === null ? null : 'Generated: '.$row->generated_title)
                    ->wrap(),
                TextColumn::make('description')
                    ->label('Description shown')
                    ->getStateUsing(fn (ProductSeoMeta $row): string => $row->meta_description ?? $row->generated_description ?? '(none)')
                    ->wrap()
                    ->limit(100),
                TextColumn::make('override')
                    ->label('Override')
                    ->getStateUsing(fn (ProductSeoMeta $row): string => $row->meta_title !== null || $row->meta_description !== null ? 'Yes' : 'No')
                    ->badge()
                    ->color(fn (ProductSeoMeta $row): string => $row->meta_title !== null || $row->meta_description !== null ? 'success' : 'gray'),
                TextColumn::make('needs_review')
                    ->label('Flag')
                    // A flag from generation time is only still actionable while there is no override: once staff
                    // set one, the row shows Resolved rather than the original reason, so the queue does not nag
                    // about something already fixed.
                    ->getStateUsing(fn (ProductSeoMeta $row): string => match (true) {
                        ! $row->needs_review => 'OK',
                        $row->meta_title !== null || $row->meta_description !== null => 'Resolved',
                        default => self::REASONS[$row->review_reason] ?? 'Needs review',
                    })
                    ->badge()
                    ->color(fn (ProductSeoMeta $row): string => $row->needs_review && $row->meta_title === null && $row->meta_description === null ? 'warning' : 'success'),
                TextColumn::make('updated_at')->label('Changed')->since()->sortable(),
            ])
            ->filters([
                TernaryFilter::make('needs_review')->label('Flagged at generation'),
            ])
            ->recordActions([
                Action::make('editOverride')
                    ->label('Edit override')
                    ->icon('heroicon-o-pencil-square')
                    ->modalHeading(fn (ProductSeoMeta $row): string => 'SEO override for '.self::productName($row->product))
                    ->modalDescription('Leave a field blank to use the generated version shown below it.')
                    ->schema([
                        TextInput::make('meta_title')
                            ->label('Meta title')
                            ->maxLength(255)
                            ->helperText(fn (ProductSeoMeta $row): string => 'Generated: '.$row->generated_title),
                        Textarea::make('meta_description')
                            ->label('Meta description')
                            ->maxLength(500)
                            ->rows(3)
                            ->helperText(fn (ProductSeoMeta $row): string => 'Generated: '.($row->generated_description ?? '(none)')),
                    ])
                    ->fillForm(fn (ProductSeoMeta $row): array => ['meta_title' => $row->meta_title, 'meta_description' => $row->meta_description])
                    ->action(function (ProductSeoMeta $row, array $data): void {
                        $row->update([
                            'meta_title' => filled($data['meta_title'] ?? null) ? $data['meta_title'] : null,
                            'meta_description' => filled($data['meta_description'] ?? null) ? $data['meta_description'] : null,
                        ]);

                        Notification::make()->title('SEO override saved')->success()->send();
                    }),
            ])
            ->emptyStateHeading('No products yet')
            ->emptyStateDescription('Rows appear once catalogue:generate-seo-meta has run (scheduled hourly).');
    }

    public static function getPages(): array
    {
        return ['index' => ListProductSeoMeta::route('/')];
    }
}
