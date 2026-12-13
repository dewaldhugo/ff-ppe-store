<?php

declare(strict_types=1);

namespace App\Admin\Pages;

use App\Admin\WebsiteContent;
use App\Domain\Content\AboutContent;
use App\Models\AboutPageContent;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\MarkdownEditor;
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
 * About page in the admin: the page heading and the text of /about. The text is written in Markdown (headings with ##, lists with
 * -, bold with **, links with [words](address)); HTML is allowed too and is cleaned when it is shown (AboutContent::html: scripts, frames, forms and event attributes are removed, unsafe links refused). One saved
 * version; "Reset to the standard words" deletes it so the page falls back to the standard words in AboutContent. For staff who
 * manage products (`catalog:manage-products`), and admins, like Hero content.
 */
final class AboutPageEditor extends Page
{
    protected static ?string $slug = 'about-page';

    protected static ?string $title = 'About page';

    protected static ?string $navigationLabel = 'About page';

    protected static ?int $navigationSort = 6;

    /** @var array<string, mixed>|null */
    public ?array $data = [];

    public static function getNavigationIcon(): ?string
    {
        return 'heroicon-o-information-circle';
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
                ->label('Page heading')
                ->required()
                ->maxLength(200)
                ->helperText('The large heading at the top of the About page. Plain text.'),
            MarkdownEditor::make('body')
                ->label('Text')
                ->required()
                ->maxLength(20000)
                ->minHeight('28rem')
                ->toolbarButtons(['bold', 'italic', 'link', 'heading', 'bulletList', 'orderedList', 'undo', 'redo'])
                ->helperText('Use the buttons, or type: ## for a heading, - for a list item, **bold**, [words](address) for a link. Leave a blank line between paragraphs. You can also type or paste HTML (headings, lists, links, images, tables); scripts, frames, forms and unsafe links are removed when the page is shown.'),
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
                ->modalDescription('The saved heading and text are deleted and the About page goes back to its standard words.')
                ->action(fn () => $this->resetToStandard()),
        ];
    }

    #[Exposed]
    public function save(): void
    {
        $data = $this->form->getState();

        $page = AboutPageContent::query()->orderBy('id')->first() ?? new AboutPageContent;
        $page->fill([
            'heading' => trim((string) $data['heading']),
            'body' => trim((string) $data['body']),
        ])->save();

        Notification::make()->title('Saved')->success()->send();
    }

    private function resetToStandard(): void
    {
        AboutPageContent::query()->delete();
        $this->fillForm();

        Notification::make()->title('The About page uses its standard words again')->success()->send();
    }

    private function fillForm(): void
    {
        $this->form->fill(app(AboutContent::class)->get());
    }
}
