<?php

declare(strict_types=1);

use App\Models\User;
use Filament\Forms\Components\TextInput;
use Livewire\Livewire;
use Lunar\Admin\Filament\Resources\CustomerResource\Pages\EditCustomer;
use Lunar\Admin\Filament\Resources\CustomerResource\RelationManagers\UserRelationManager;
use Lunar\Admin\Models\Staff;
use Lunar\Models\Customer;

// The Edit user modal on Customer > Users (App\Admin\Extensions\CustomerUserPasswordRevealExtension): staff
// can reveal what they are typing into New Password and Confirm New Password, which Lunar's own modal does not offer.

it('lets staff reveal the new password and confirm new password fields on the Edit user modal', function (): void {
    $this->actingAs(Staff::factory()->create(['admin' => true]), 'staff');

    $customer = Customer::query()->create(['first_name' => 'Jo', 'last_name' => 'Builder', 'company_name' => 'Builder Ltd']);
    $user = User::factory()->create(['email' => 'jo@builder.example']);
    $customer->users()->attach($user);

    Livewire::test(UserRelationManager::class, ['ownerRecord' => $customer, 'pageClass' => EditCustomer::class])
        ->mountTableAction('edit', $user)
        // The modal's markup is not in the relation manager's own render, so check the fields themselves.
        ->assertSchemaComponentExists('password', checkComponentUsing: fn (TextInput $field): bool => $field->isPasswordRevealable())
        ->assertSchemaComponentExists('password_confirmation', checkComponentUsing: fn (TextInput $field): bool => $field->isPasswordRevealable());
});
