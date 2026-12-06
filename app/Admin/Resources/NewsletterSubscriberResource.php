<?php

declare(strict_types=1);

namespace App\Admin\Resources;

use App\Admin\Resources\NewsletterSubscriberResource\Pages\ListNewsletterSubscribers;
use App\Models\NewsletterSubscriber;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Facades\Filament;
use Filament\Resources\Resource;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

/**
 * The newsletter sign-ups in the admin (Sales): the addresses captured by the footer form (App\Livewire\Newsletter\SignUp), newest
 * first, searchable, with a CSV download of every address. Read only apart from removing an address (someone who asks to be taken
 * off the list). Admins only: the list is personal data.
 */
final class NewsletterSubscriberResource extends Resource
{
    protected static ?string $model = NewsletterSubscriber::class;

    protected static ?string $slug = 'newsletter-sign-ups';

    protected static ?string $modelLabel = 'newsletter sign-up';

    protected static ?string $pluralModelLabel = 'newsletter sign-ups';

    protected static ?int $navigationSort = 5;

    public static function getNavigationIcon(): ?string
    {
        return 'heroicon-o-envelope';
    }

    public static function getNavigationLabel(): string
    {
        return 'Newsletter sign-ups';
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
        return self::canViewAny();
    }

    public static function canDeleteAny(): bool
    {
        return self::canViewAny();
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('email')->label('Email address')->searchable()->sortable()->copyable()->weight('bold'),
                TextColumn::make('created_at')->label('Signed up')->dateTime('j M Y, H:i')->description(fn (NewsletterSubscriber $row): string => $row->created_at?->diffForHumans() ?? '')->sortable(),
            ])
            ->recordActions([DeleteAction::make()->modalHeading('Remove this address?')->modalDescription('It is taken off the list for good.')])
            ->toolbarActions([BulkActionGroup::make([DeleteBulkAction::make()])])
            ->emptyStateHeading('No sign-ups yet')
            ->emptyStateDescription('Addresses typed into the newsletter box in the footer appear here.');
    }

    public static function getPages(): array
    {
        return ['index' => ListNewsletterSubscribers::route('/')];
    }
}
