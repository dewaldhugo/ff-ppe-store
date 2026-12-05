<?php

declare(strict_types=1);

namespace App\Admin\Extensions;

use Filament\Actions\EditAction;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Group;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Hash;
use Lunar\Admin\Events\CustomerUserEdited;
use Lunar\Admin\Support\Extending\RelationManagerExtension;

/**
 * Adds a reveal (show/hide) toggle to the New Password and Confirm New Password fields on the Edit user
 * modal (Customer > Users tab). Lunar's own UserRelationManager does not offer this, and the fields are
 * built inline on its EditAction rather than through extendForm(), so the whole action is redefined here,
 * the same as Lunar's, with ->revealable() added to the two password inputs.
 */
final class CustomerUserPasswordRevealExtension extends RelationManagerExtension
{
    public function extendTable(Table $table): Table
    {
        return $table->recordActions([
            EditAction::make('edit')
                ->after(fn (Model $record) => CustomerUserEdited::dispatch($record))
                ->schema([
                    Group::make([
                        TextInput::make('email')
                            ->label(__('lunarpanel::user.form.email.label'))
                            ->required()
                            ->email()
                            ->columnSpan(2),
                        TextInput::make('password')
                            ->label(__('lunarpanel::user.form.password.label'))
                            ->password()
                            ->revealable()
                            ->minLength(8)
                            ->required(fn ($record) => blank($record))
                            ->dehydrateStateUsing(fn ($state) => Hash::make($state))
                            ->dehydrated(fn (?string $state): bool => filled($state))
                            ->currentPassword(false)
                            ->confirmed(),
                        TextInput::make('password_confirmation')
                            ->label(__('lunarpanel::user.form.password_confirmation.label'))
                            ->password()
                            ->revealable()
                            ->minLength(8)
                            ->dehydrated(false),
                    ])->columns(2),
                ]),
        ]);
    }
}
