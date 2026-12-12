<?php

declare(strict_types=1);

namespace App\Admin\Pages;

use App\Admin\WebsiteContent;
use App\Domain\Catalogue\Home\HomeIntroContent;
use App\Models\HomeIntro;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Schema;
use Filament\Support\Components\Attributes\Exposed;
use Filament\Support\Enums\Alignment;

/**
 * Home intro in the admin: the heading and the text under the home page hero ("Workplace Protection Simplified" and its two
 * paragraphs by default). One saved version, edited here; a blank line in the text starts a new paragraph. "Reset to the standard
 * words" deletes the saved version so the home page falls back to config/homepage.php. For staff who manage products
 * (`catalog:manage-products`), and admins, like Hero content.
 */
final class HomeIntroPage extends Page
{
    protected static ?string $slug = 'home-intro';

    protected static ?string $title = 'Home intro';

    protected static ?string $navigationLabel = 'Home intro';

    protected static ?int $navigationSort = 4;

    /** @var array<string, mixed>|null */
    public ?array $data = [];

    public static function getNavigationIcon(): ?string
    {
        return 'heroicon-o-document-text';
    }

    public static function getNavigationGroup(): ?string
    {
        return WebsiteContent::GROUP;
    }

    public static function canAccess(): bool
    {
        return Filament::auth()->user()?->can('catalog:manage-products') === true;
    }

    public function mount(): void
    {
        $this->fillForm();
    }

    public function defaultForm(Schema $schema): Schema
    {
        return $schema->statePath('data');
    }

    public function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('heading')
                ->label('Heading')
                ->required()
                ->maxLength(200)
                ->helperText('The heading under the hero. Plain text.'),
            Textarea::make('body')
                ->label('Text')
                ->rows(10)
                ->maxLength(3000)
                ->helperText('Plain text. Leave a blank line between paragraphs. Leave empty to show the heading only.'),
        ]);
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([$this->getFormContentComponent()]);
    }

    public function getFormContentComponent(): Component
    {
        return Form::make([EmbeddedSchema::make('form')])
            ->id('form')
            ->livewireSubmitHandler('save')
            ->footer([
                Actions::make($this->getFormActions())->alignment(Alignment::Start)->key('form-actions'),
            ]);
    }

    /** @return array<Action> */
    protected function getFormActions(): array
    {
        return [
            Action::make('save')->label('Save')->submit('save')->keyBindings(['mod+s']),
            Action::make('reset')
                ->label('Reset to the standard words')
                ->color('gray')
                ->requiresConfirmation()
                ->modalDescription('The saved heading and text are deleted and the home page goes back to its standard words.')
                ->action(fn () => $this->resetToStandard()),
        ];
    }

    #[Exposed]
    public function save(): void
    {
        $data = $this->form->getState();

        $intro = HomeIntro::query()->orderBy('id')->first() ?? new HomeIntro;
        $intro->fill([
            'heading' => trim((string) $data['heading']),
            'body' => filled($data['body'] ?? null) ? trim((string) $data['body']) : null,
        ])->save();

        Notification::make()->title('Saved')->success()->send();
    }

    private function resetToStandard(): void
    {
        HomeIntro::query()->delete();
        $this->fillForm();

        Notification::make()->title('The home page uses its standard words again')->success()->send();
    }

    private function fillForm(): void
    {
        $saved = HomeIntro::query()->orderBy('id')->first();
        $defaults = app(HomeIntroContent::class)->defaults();

        $this->form->fill([
            'heading' => $saved?->heading ?? $defaults['heading'],
            'body' => $saved !== null ? (string) $saved->body : implode("\n\n", $defaults['paragraphs']),
        ]);
    }
}
