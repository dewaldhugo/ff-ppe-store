<?php

declare(strict_types=1);

namespace App\Admin\Resources;

use App\Admin\Resources\VendorMarkupResource\Pages\ListVendorMarkups;
use App\Domain\VendorSync\Import\RepriceVendorJob;
use App\Domain\VendorSync\Models\VendorMarkup;
use App\Domain\VendorSync\Normalisers\PricingRules;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Throwable;

/**
 * Vendor markups in the admin (Sales): the markup of each vendor, listing price ex VAT = vendor cost x markup. The vendors are rows of
 * `vendor_markups` (SJ, FS and BS; a new vendor gets a row of its own). One with no markup set uses the default (VENDORSYNC_MARKUP, else 1.5). Saving a markup
 * can also reprice the vendor's current listing prices at once (App\Domain\VendorSync\Import\VendorRepricer, queued): it works from the
 * stored cost and changes listing prices only, so orders and invoices keep the price they were placed at, and client prices are
 * untouched. Admins only: it changes what customers pay.
 */
final class VendorMarkupResource extends Resource
{
    protected static ?string $model = VendorMarkup::class;

    protected static ?string $slug = 'vendor-markups';

    protected static ?string $modelLabel = 'vendor markup';

    protected static ?string $pluralModelLabel = 'vendor markups';

    protected static ?int $navigationSort = 4;

    public static function getNavigationIcon(): ?string
    {
        return 'heroicon-o-calculator';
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

    /** The markup in force for a vendor: the one set here, or the default, to two decimals. */
    public static function currentMarkup(VendorMarkup $row): string
    {
        try {
            $markup = PricingRules::markup($row->vendor_code);
        } catch (Throwable) {
            $markup = (string) config('vendorsync.markup');
        }

        return number_format((float) $markup, 2, '.', '');
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('name')
            ->paginated(false)
            ->columns([
                TextColumn::make('name')->label('Vendor')->weight('bold')->description(fn (VendorMarkup $row): string => $row->vendor_code),
                TextColumn::make('markup')
                    ->label('Markup')
                    ->getStateUsing(fn (VendorMarkup $row): string => '× '.self::currentMarkup($row))
                    ->description(fn (VendorMarkup $row): string => $row->markup === null ? 'Default, none set' : 'Set here'),
                TextColumn::make('applied')
                    ->label('Listing prices were last set at')
                    ->getStateUsing(fn (VendorMarkup $row): string => $row->applied_markup === null ? 'By the importer' : '× '.number_format((float) $row->applied_markup, 2))
                    ->description(function (VendorMarkup $row): ?string {
                        if ($row->applied_at === null) {
                            return null;
                        }

                        $behind = (float) $row->applied_markup !== (float) self::currentMarkup($row);

                        return ($behind ? 'Behind the markup: reprice to apply it. ' : '').'Repriced '.$row->applied_at->diffForHumans();
                    }),
            ])
            ->recordActions([
                Action::make('setMarkup')
                    ->label('Set markup')
                    ->icon('heroicon-o-pencil-square')
                    ->modalHeading(fn (VendorMarkup $row): string => 'Markup for '.$row->name)
                    ->modalDescription('Listing price ex VAT = vendor cost × markup, to the penny. Orders and invoices already placed keep their price; client prices are not touched.')
                    ->schema([
                        TextInput::make('markup')
                            ->label('Markup')
                            ->required()
                            ->numeric()
                            ->minValue(1)
                            ->maxValue(5)
                            ->step(0.01)
                            ->prefix('×')
                            ->helperText('From 1.00 to 5.00. 1.50 puts 50% on the vendor cost.'),
                        Toggle::make('reprice')
                            ->label("Reprice this vendor's current listing prices now")
                            ->default(true)
                            ->helperText('Runs in the background and takes a minute or two. Without it the new markup applies to products as the importer next updates them.'),
                    ])
                    ->fillForm(fn (VendorMarkup $row): array => ['markup' => self::currentMarkup($row), 'reprice' => true])
                    ->action(function (VendorMarkup $row, array $data): void {
                        $row->update(['markup' => number_format((float) $data['markup'], 2, '.', '')]);

                        $reprice = (bool) ($data['reprice'] ?? false);

                        if ($reprice) {
                            RepriceVendorJob::dispatch($row->vendor_code);
                        }

                        Notification::make()
                            ->title('Markup for '.$row->name.' saved')
                            ->body($reprice ? 'Repricing its listing prices in the background.' : 'Listing prices change as the importer next updates each product, or use Reprice now.')
                            ->success()
                            ->send();
                    }),
                Action::make('reprice')
                    ->label('Reprice now')
                    ->icon('heroicon-o-arrow-path')
                    ->requiresConfirmation()
                    ->modalHeading(fn (VendorMarkup $row): string => 'Reprice '.$row->name.' now?')
                    ->modalDescription(fn (VendorMarkup $row): string => 'Every priced '.$row->name.' variant is set to its vendor cost × '.self::currentMarkup($row).'. Only listing prices change.')
                    ->action(function (VendorMarkup $row): void {
                        RepriceVendorJob::dispatch($row->vendor_code);

                        Notification::make()->title('Repricing '.$row->name.' in the background')->success()->send();
                    }),
            ])
            ->emptyStateHeading('No vendors');
    }

    public static function getPages(): array
    {
        return ['index' => ListVendorMarkups::route('/')];
    }
}
