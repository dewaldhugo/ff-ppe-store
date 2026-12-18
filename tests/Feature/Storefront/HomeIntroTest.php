<?php

declare(strict_types=1);

use App\Admin\Pages\HomeIntroPage;
use App\Admin\WebsiteContent;
use App\Domain\Catalogue\Home\HomeIntroContent;
use App\Models\HomeIntro;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Livewire\Livewire;
use Lunar\Admin\Models\Staff;

// The heading and text under the hero (the "Workplace Protection Simplified" block) are edited in the admin (Website Content, Home
// intro). Until something is saved the words of config/homepage.php are shown.

function introHtml(object $test): string
{
    $html = $test->get(route('home'))->assertOk()->getContent();
    preg_match('#<div[^>]*data-home-industries.*?data-industries-heading#s', $html, $block);

    return $block[0] ?? '';
}

function introStaff(bool $admin = true): Staff
{
    $staff = Staff::factory()->create(['admin' => $admin]);

    test()->actingAs($staff, 'staff');
    Filament::setCurrentPanel(Filament::getPanel('lunar'));

    return $staff;
}

it('shows the standard heading and two paragraphs from config until something is saved', function (): void {
    $block = introHtml($this);

    expect($block)->toContain('Workplace Protection Simplified')
        ->and(substr_count($block, '<p>'))->toBe(2)
        ->and(app(HomeIntroContent::class)->get())->toBe(app(HomeIntroContent::class)->defaults());
});

it('shows the saved heading and text instead, one paragraph for each blank line', function (): void {
    HomeIntro::query()->create(['heading' => 'Our new heading', 'body' => "First paragraph.\n\nSecond one.\r\n\r\n\r\nThird."]);

    $block = introHtml($this);

    expect($block)->toContain('Our new heading')->not->toContain('Workplace Protection Simplified')
        ->and($block)->toContain('<p>First paragraph.</p>')->toContain('<p>Second one.</p>')->toContain('<p>Third.</p>')
        ->and(substr_count($block, '<p>'))->toBe(3);
});

it('shows only the heading when the saved text is empty', function (): void {
    HomeIntro::query()->create(['heading' => 'Just a heading', 'body' => null]);

    expect(introHtml($this))->toContain('Just a heading')->not->toContain('data-industries-intro');
});

it('escapes what is saved, so it can never add markup to the home page', function (): void {
    HomeIntro::query()->create(['heading' => 'Tough <b>boots</b>', 'body' => '<script>alert(1)</script>']);

    $block = introHtml($this);

    expect($block)->toContain('Tough &lt;b&gt;boots&lt;/b&gt;')->not->toContain('<script>alert')->not->toContain('<b>boots');
});

it('splits text into paragraphs on blank lines only', function (): void {
    expect(HomeIntroContent::paragraphs("One\nstill one\n\nTwo\n \nThree\n\n\n"))->toBe(["One\nstill one", 'Two', 'Three'])
        ->and(HomeIntroContent::paragraphs("  \n"))->toBe([]);
});

it('opens the admin page with the standard words filled in, in the Website Content group', function (): void {
    introStaff();

    expect(HomeIntroPage::getNavigationGroup())->toBe(WebsiteContent::GROUP);

    Livewire::test(HomeIntroPage::class)
        ->assertFormSet(['heading' => 'Workplace Protection Simplified']);
});

it('saves the heading and text from the admin and shows them on the home page', function (): void {
    introStaff();

    Livewire::test(HomeIntroPage::class)
        ->fillForm(['heading' => 'Edited heading', 'body' => "Para one.\n\nPara two."])
        ->call('save')
        ->assertHasNoFormErrors();

    expect(HomeIntro::query()->count())->toBe(1)
        ->and(introHtml($this))->toContain('Edited heading')->toContain('<p>Para one.</p>')->toContain('<p>Para two.</p>');
});

it('keeps one saved version when saved twice', function (): void {
    introStaff();

    Livewire::test(HomeIntroPage::class)->fillForm(['heading' => 'One', 'body' => 'A'])->call('save');
    Livewire::test(HomeIntroPage::class)->fillForm(['heading' => 'Two', 'body' => 'B'])->call('save');

    expect(HomeIntro::query()->count())->toBe(1)->and(HomeIntro::query()->first()->heading)->toBe('Two');
});

it('requires a heading', function (): void {
    introStaff();

    Livewire::test(HomeIntroPage::class)->fillForm(['heading' => ''])->call('save')->assertHasFormErrors(['heading']);

    expect(HomeIntro::query()->count())->toBe(0);
});

it('goes back to the standard words when reset', function (): void {
    introStaff();
    HomeIntro::query()->create(['heading' => 'Custom', 'body' => 'Custom text']);

    Livewire::test(HomeIntroPage::class)->callAction(TestAction::make('reset')->schemaComponent('form-actions', schema: 'content'));

    expect(HomeIntro::query()->count())->toBe(0)->and(introHtml($this))->toContain('Workplace Protection Simplified');
});

it('is for staff who manage products, and admins', function (): void {
    $staff = Staff::factory()->create(['admin' => false]);
    $this->actingAs($staff, 'staff');
    Filament::setCurrentPanel(Filament::getPanel('lunar'));

    expect(HomeIntroPage::canAccess())->toBeFalse();

    $staff->givePermissionTo('catalog:manage-products');

    expect(HomeIntroPage::canAccess())->toBeTrue();
});
