<?php

declare(strict_types=1);

use App\Admin\Resources\NewsletterSubscriberResource;
use App\Admin\Resources\NewsletterSubscriberResource\Pages\ListNewsletterSubscribers;
use App\Models\NewsletterSubscriber;
use Filament\Facades\Filament;
use Livewire\Livewire;
use Lunar\Admin\Models\Staff;

// The newsletter sign-ups in the admin (Sales): admins only, newest first, remove an address, download every address as a CSV.

function newsletterAdmin(bool $admin = true): Staff
{
    $staff = Staff::factory()->create(['admin' => $admin]);

    test()->actingAs($staff, 'staff');
    Filament::setCurrentPanel(Filament::getPanel('lunar'));

    return $staff;
}

it('is for admins only and sits under Sales', function (): void {
    NewsletterSubscriber::create(['email' => 'first@example.com']);

    newsletterAdmin(admin: false);

    expect(NewsletterSubscriberResource::canViewAny())->toBeFalse();
    $this->get(NewsletterSubscriberResource::getUrl('index'))->assertForbidden();

    newsletterAdmin(admin: true);

    expect(NewsletterSubscriberResource::canViewAny())->toBeTrue()
        ->and(NewsletterSubscriberResource::getNavigationGroup())->toBe(__('lunarpanel::global.sections.sales'));
    $this->get(NewsletterSubscriberResource::getUrl('index'))->assertSuccessful()->assertSee('first@example.com');
});

it('lists the addresses and removes one', function (): void {
    newsletterAdmin();

    $keep = NewsletterSubscriber::create(['email' => 'keep@example.com']);
    $drop = NewsletterSubscriber::create(['email' => 'drop@example.com']);

    Livewire::test(ListNewsletterSubscribers::class)
        ->assertCanSeeTableRecords([$keep, $drop])
        ->callTableAction('delete', $drop);

    expect(NewsletterSubscriber::query()->pluck('email')->all())->toBe(['keep@example.com']);
});

it('downloads every address as a CSV', function (): void {
    newsletterAdmin();

    NewsletterSubscriber::create(['email' => 'one@example.com']);
    NewsletterSubscriber::create(['email' => 'two@example.com']);

    Livewire::test(ListNewsletterSubscribers::class)
        ->callAction('download')
        ->assertFileDownloaded('newsletter-sign-ups-'.now()->format('Y-m-d').'.csv', 'one@example.com');
});
