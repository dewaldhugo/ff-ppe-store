<?php

declare(strict_types=1);

use App\Admin\Pages\AboutPageEditor;
use App\Admin\WebsiteContent;
use App\Domain\Content\AboutContent;
use App\Models\AboutPageContent;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Livewire\Livewire;
use Lunar\Admin\Models\Staff;

function aboutHtml(object $test): string
{
    return $test->get(route('about'))->assertOk()->getContent();
}

function aboutStaff(bool $admin = true): Staff
{
    $staff = Staff::factory()->create(['admin' => $admin]);

    test()->actingAs($staff, 'staff');
    Filament::setCurrentPanel(Filament::getPanel('lunar'));

    return $staff;
}

it('serves the about page at /about in the standard layout', function (): void {
    expect(route('about', absolute: false))->toBe('/about');

    $html = aboutHtml($this);

    expect($html)->toContain('<title>About Our Trade PPE Supplier | ')
        ->and($html)->toContain('id="main"')
        ->and($html)->toContain('<footer')
        ->and($html)->toContain('<nav aria-label="Main"')
        ->and(substr_count($html, '<h1'))->toBe(1)
        ->and($html)->toContain('About Frontline Safety Gear</h1>');
});

it('shows the supplied copy, as plain text with no image and no columns', function (): void {
    $html = aboutHtml($this);

    expect($html)->toContain('<h2>Your Frontline. Our Priority.</h2>')
        ->and($html)->toContain('Frontline began in 2020 as a specialist safety footwear supplier.')
        ->and($html)->toContain('Safety Jogger, Helly Hansen, Hi-Tec and Amblers.')
        ->and($html)->toContain('Today we supply businesses across the UK and EU, from small contractors to teams of hundreds.')
        ->and($html)->toContain('<h2>What working with us looks like</h2>')
        ->and($html)->toContain('<li><strong>One supplier, the full range.</strong> Footwear, apparel, PPE and accessories from a single trade account.</li>')
        ->and($html)->toContain('<li><strong>Wear trials.</strong> Your team tries the product before you commit to an order.</li>')
        ->and($html)->toContain('<li><strong>Fair bulk pricing.</strong> Rates built around how much you buy, not a one-size list price.</li>')
        ->and($html)->toContain('<li><strong>Support when you need it.</strong> A named contact who knows your account.</li>')
        ->and($html)->toContain('<h2>Why it matters</h2>')
        ->and($html)->toContain('Safety kit only works if people actually wear it.')
        ->and($html)->toContain('<h2>Talk to us</h2>')
        ->and($html)->not->toContain('data-about-image')->not->toContain('frontline-team')->not->toContain('data-about-columns')
        ->and($html)->not->toContain('lifestyle range')->not->toContain('keep the UK moving');

    foreach (['Bridge', 'Greenwich', 'Thames Water', 'Siemens', 'scaffolding'] as $old) {
        expect($html)->not->toContain($old);
    }
});

it('puts the sections in order and links Talk to us to Register, Wear Trials, the email and the phone from config', function (): void {
    config()->set('store.email', 'info@example.test');
    config()->set('store.phone', '+44 1234 567890');

    $html = aboutHtml($this);

    expect(strpos($html, 'Your Frontline. Our Priority.'))->toBeLessThan(strpos($html, 'What working with us looks like'))
        ->and(strpos($html, 'What working with us looks like'))->toBeLessThan(strpos($html, 'Why it matters'))
        ->and(strpos($html, 'Why it matters'))->toBeLessThan(strpos($html, 'Talk to us'))
        ->and($html)->toContain('<a href="'.route('register', absolute: false).'">Open a trade account</a>')
        ->and($html)->toContain('<a href="'.route('wear-trials', absolute: false).'">arrange a wear trial</a>')
        ->and($html)->toContain('<a href="mailto:info@example.test">info@example.test</a>')
        ->and($html)->toContain('<a href="tel:+441234567890">+44 1234 567890</a>');
});

it('shows the saved heading and text, with Markdown turned into HTML', function (): void {
    AboutPageContent::query()->create(['heading' => 'Who we are', 'body' => "## A heading\n\nA paragraph with **bold** and a [link](/contact).\n\n- one\n- two"]);

    $html = aboutHtml($this);

    expect($html)->toContain('Who we are</h1>')->not->toContain('About Frontline Safety Gear</h1>')
        ->and($html)->toContain('<h2>A heading</h2>')->toContain('<strong>bold</strong>')->toContain('<a href="/contact">link</a>')
        ->and($html)->toContain('<li>one</li>')->not->toContain('Frontline began in 2020');
});

it('never lets typed Markdown add a script, raw HTML or an unsafe link to the page', function (): void {
    AboutPageContent::query()->create(['heading' => 'Tough <b>boots</b>', 'body' => '[bad](javascript:alert(3)) and [worse](data:text/html;base64,AAAA)']);

    $html = aboutHtml($this);

    expect($html)->toContain('Tough &lt;b&gt;boots&lt;/b&gt;')
        ->and($html)->not->toContain('href="javascript:')->not->toContain('href="data:');
});

it('cleans HTML typed in the text: scripts go with their content, event attributes are dropped and unsafe links are refused', function (): void {
    AboutPageContent::query()->create(['heading' => 'Tough boots', 'body' => "<script>alert(1)</script>\n\n<img src=x onerror=alert(2)>\n\n<a href=\"javascript:alert(3)\">bad</a> and <a href=\"data:text/html;base64,AAAA\">worse</a>"]);

    $html = aboutHtml($this);

    expect($html)->not->toContain('<script>alert')->not->toContain('alert(1)')->not->toContain('onerror')
        ->and($html)->not->toContain('href="javascript:')->not->toContain('href="data:');
});

it('has the standard words as the editor default, and opens in the Website Content group', function (): void {
    aboutStaff();

    expect(AboutPageEditor::getNavigationGroup())->toBe(WebsiteContent::GROUP);

    Livewire::test(AboutPageEditor::class)->assertFormSet(['heading' => AboutContent::DEFAULT_HEADING, 'body' => app(AboutContent::class)->defaults()['body']]);
});

it('saves the heading and text from the admin and shows them on the page, keeping one saved version', function (): void {
    aboutStaff();

    Livewire::test(AboutPageEditor::class)->fillForm(['heading' => 'One', 'body' => 'Para one.'])->call('save')->assertHasNoFormErrors();
    Livewire::test(AboutPageEditor::class)->fillForm(['heading' => 'Two', 'body' => 'Para two.'])->call('save')->assertHasNoFormErrors();

    expect(AboutPageContent::query()->count())->toBe(1)
        ->and(aboutHtml($this))->toContain('Two</h1>')->toContain('<p>Para two.</p>');
});

it('requires a heading and some text', function (): void {
    aboutStaff();

    Livewire::test(AboutPageEditor::class)->fillForm(['heading' => '', 'body' => ''])->call('save')->assertHasFormErrors(['heading', 'body']);

    expect(AboutPageContent::query()->count())->toBe(0);
});

it('goes back to the standard words when reset', function (): void {
    aboutStaff();
    AboutPageContent::query()->create(['heading' => 'Custom', 'body' => 'Custom text']);

    Livewire::test(AboutPageEditor::class)->callAction(TestAction::make('reset')->schemaComponent('form-actions', schema: 'content'));

    expect(AboutPageContent::query()->count())->toBe(0)->and(aboutHtml($this))->toContain('About Frontline Safety Gear</h1>');
});

it('is for staff who manage products, and admins', function (): void {
    $staff = Staff::factory()->create(['admin' => false]);
    $this->actingAs($staff, 'staff');
    Filament::setCurrentPanel(Filament::getPanel('lunar'));

    expect(AboutPageEditor::canAccess())->toBeFalse();

    $staff->givePermissionTo('catalog:manage-products');

    expect(AboutPageEditor::canAccess())->toBeTrue();
});

it('uses UK English and no em dashes in the standard words', function (): void {
    $text = app(AboutContent::class)->defaults()['body'];

    expect($text)->not->toContain('—')->and($text)->not->toMatch('/\b(organization|program|center|color|behavior)\b/i');
});
