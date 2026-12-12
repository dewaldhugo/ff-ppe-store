<?php

declare(strict_types=1);

use App\Domain\Enquiries\UploadedFileAttachments;
use App\Livewire\Careers\ApplicationForm;
use App\Livewire\Careers\PartnerForm;
use App\Mail\CareersApplicationReceived;
use App\Mail\ChannelPartnerApplicationReceived;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Livewire;

// The Careers and Partnerships page (/careers): a spontaneous application and a channel partner application, each emailed to the
// same people as a new order with the files attached. Nothing is stored.

beforeEach(function (): void {
    config()->set('store.noindex', true);
    config()->set('store.order_notification_emails', 'staff.one@example.test');
    Mail::fake();
    RateLimiter::clear('careers-application:127.0.0.1');
    RateLimiter::clear('channel-partner:127.0.0.1');
});

/** @return array<string, mixed> */
function careersApplication(array $overrides = []): array
{
    return [
        'name' => 'Alex Taylor',
        'email' => 'alex@example.test',
        'phone' => '+44 20 7946 0000',
        'details' => 'Ten years in B2B sales for industrial supplies.',
        'cv' => UploadedFile::fake()->create('alex-cv.pdf', 200, 'application/pdf'),
        'coverLetter' => null,
        'privacy' => true,
        ...$overrides,
    ];
}

/** @return array<string, mixed> */
function partnerApplication(array $overrides = []): array
{
    return [
        'name' => 'Priya Shah',
        'email' => 'priya@example.test',
        'phone' => '',
        'territory' => 'Ireland, the whole island',
        'occupation' => 'Independent sales agent',
        'networks' => 'Construction and logistics buyers across Leinster.',
        'experience' => 'Fifteen years selling industrial consumables to contractors.',
        'linkedin' => 'https://www.linkedin.com/in/priya-example',
        'introduction' => 'I know most of the safety managers in the region.',
        'cv' => null,
        'privacy' => true,
        ...$overrides,
    ];
}

function fillCareers(Livewire\Features\SupportTesting\Testable $component, array $values): Livewire\Features\SupportTesting\Testable
{
    foreach ($values as $property => $value) {
        $component->set($property, $value);
    }

    return $component;
}

it('serves the page at /careers with one heading, in the standard layout', function (): void {
    expect(route('careers', absolute: false))->toBe('/careers');

    $html = $this->get(route('careers'))->assertOk()->getContent();

    expect($html)->toContain('<title>Careers &amp; Partnerships | ')
        ->and($html)->toContain('id="main"')
        ->and($html)->toContain('<footer')
        ->and(substr_count($html, '<h1'))->toBe(1)
        ->and($html)->toContain('Careers &amp; Partnerships</h1>')
        ->and($html)->toContain('Grow with Frontline Safety Gear')
        ->and($html)->toContain('data-careers-form')->toContain('data-partner-form');
});

it('has the client copy for both doors and publishes no rates or exclusive territory', function (): void {
    $html = $this->get(route('careers'))->assertOk()->getContent();

    expect($html)->toContain('>Career Opportunities</h2>')
        ->and($html)->toContain('We welcome spontaneous applications from motivated individuals')
        ->and($html)->toContain('>Become a Channel Partner</h2>')
        ->and($html)->toContain('Do you have established business relationships within a particular region, territory, country or industry?')
        ->and($html)->toContain('>Why partner with Frontline?</h3>')
        ->and(substr_count($html, '<li>', strpos($html, 'data-careers-benefits')))->toBeGreaterThanOrEqual(6)
        ->and($html)->not->toMatch('/\d+\s?%/')->not->toContain('exclusive')->not->toContain('lifetime');
});

it('shows the two doors as two tabs, Career Opportunities first, each controlling its own panel', function (): void {
    $html = $this->get(route('careers'))->assertOk()->getContent();

    preg_match('#<div role="tablist"[^>]*>(.*?)</div>#s', $html, $list);
    preg_match_all('#<button[^>]*role="tab"[^>]*data-careers-tab="(\w+)"[^>]*>([^<]+)</button>#', $list[1] ?? '', $tabs, PREG_SET_ORDER);

    expect($list[0] ?? '')->toContain('aria-label="Careers and partnerships"')
        ->and(array_map(fn (array $tab): array => [$tab[1], $tab[2]], $tabs))->toBe([['careers', 'Career Opportunities'], ['partners', 'Become a Channel Partner']])
        ->and($html)->toContain('id="tab-careers"')->toContain('aria-controls="careers"')->toContain('id="tab-partners"')->toContain('aria-controls="partners"')
        ->and($html)->toMatch('#<section id="careers" role="tabpanel" aria-labelledby="tab-careers" x-show="tab === \'careers\'"#')
        ->and($html)->toMatch('#<section id="partners" role="tabpanel" aria-labelledby="tab-partners" x-show="tab === \'partners\'" x-cloak#')
        ->and(strpos($html, 'data-careers-opportunities'))->toBeLessThan(strpos($html, 'data-careers-partners'));
});

it('opens the second tab for #partners and moves between the tabs with the arrow keys, Home and End', function (): void {
    $html = $this->get(route('careers'))->assertOk()->getContent();

    expect($html)->toContain("tab: 'careers'")
        ->and($html)->toContain("hash === '#partners' || hash === '#partners-form'")
        ->and($html)->toContain('x-on:keydown.arrow-right.prevent="move(1)"')->toContain('x-on:keydown.arrow-left.prevent="move(-1)"')
        ->and($html)->toContain('x-on:keydown.home.prevent')->toContain('x-on:keydown.end.prevent');
});

it('keeps both forms on the page when a tab is hidden, with each copy beside its form and the buttons pointing at the forms', function (): void {
    $html = $this->get(route('careers'))->assertOk()->getContent();

    expect($html)->toContain('data-careers-form')->toContain('data-partner-form')
        ->and(substr_count($html, 'lg:grid-cols-[minmax(0,35fr)_minmax(0,65fr)]'))->toBe(2)
        ->and($html)->toContain('id="careers-form"')->not->toContain('Submit your CV and covering letter')->not->toContain('href="#careers-form"')
        ->and($html)->toContain('id="partners-form"')->not->toContain('Apply to become a Channel Partner')->not->toContain('href="#partners-form"');
});

it('shows a mosaic of the five category photos under the career copy and of six industry photos under the partner copy, in place of the buttons', function (): void {
    $html = $this->get(route('careers'))->assertOk()->getContent();

    preg_match('#<div[^>]*data-careers-career-image>(.*?)</div>#s', $html, $career);
    preg_match('#<div[^>]*data-careers-partner-image>(.*?)</div>#s', $html, $partner);
    preg_match_all('#data-mosaic-tile="([a-z-]+)"#', $career[1] ?? '', $categoryTiles);
    preg_match_all('#data-mosaic-tile="([a-z-]+)"#', $partner[1] ?? '', $industryTiles);

    expect($categoryTiles[1])->toBe(['safety-footwear', 'apparel', 'ppe-gear', 'non-safety-footwear', 'accessories'])
        ->and($industryTiles[1])->toBe(['construction', 'logistics', 'oilandgas', 'automotive', 'medical', 'catering'])
        ->and($career[1])->toContain('images/categories/safety-footwear.jpg')->not->toContain('<picture')
        ->and($partner[1])->toContain('type="image/webp"')->toContain('width="240"')->toContain('height="224"')
        ->and(strpos($html, 'we would love to hear from you.'))->toBeLessThan(strpos($html, 'data-careers-career-image'))
        ->and(strpos($html, 'data-careers-career-image'))->toBeLessThan(strpos($html, 'id="careers-form"'))
        ->and(strpos($html, 'Whether you are an established industry professional'))->toBeLessThan(strpos($html, 'data-careers-partner-image'))
        ->and(strpos($html, 'data-careers-partner-image'))->toBeLessThan(strpos($html, 'id="partners-form"'));

    foreach ($categoryTiles[1] as $handle) {
        expect(public_path("images/categories/{$handle}.jpg"))->toBeFile();
    }

    foreach ($industryTiles[1] as $slug) {
        expect(resource_path("images/industries/{$slug}.webp"))->toBeFile()->and(resource_path("images/industries/{$slug}.jpg"))->toBeFile();
    }
});

it('is linked from the footer under Company', function (): void {
    $html = $this->get(route('about'))->assertOk()->getContent();

    preg_match('#<footer.*?</footer>#s', $html, $footer);
    preg_match('#<h2[^>]*>Company</h2>(.*?)</nav>#s', $footer[0] ?? '', $company);

    expect($company[1] ?? '')->toContain('href="'.route('careers').'"')->toContain('>Careers &amp; Partnerships</a>');
});

it('labels the spontaneous form fields, requires the CV and the privacy tick and takes files', function (): void {
    $html = $this->get(route('careers'))->assertOk()->getContent();

    preg_match('#<div data-careers-form>.*?</form>#s', $html, $form);

    expect($form[0] ?? '')->toContain('for="careers-name"')->toContain('for="careers-email"')->toContain('for="careers-phone"')->toContain('for="careers-details"')
        ->and($form[0])->toContain('for="careers-cv"')->toContain('type="file"')->toContain('accept=".pdf,.doc,.docx"')
        ->and($form[0])->toContain('for="careers-cover"')->toContain('data-careers-privacy')->toContain('href="'.route('privacy').'"');
});

it('emails a spontaneous application with the CV attached, the applicant as reply-to, and clears the form', function (): void {
    fillCareers(Livewire::test(ApplicationForm::class), careersApplication(['coverLetter' => UploadedFile::fake()->create('letter.docx', 50)]))
        ->call('submit')
        ->assertHasNoErrors()
        ->assertSet('sent', true)
        ->assertSet('name', '')
        ->assertSet('privacy', false);

    Mail::assertSent(CareersApplicationReceived::class, function (CareersApplicationReceived $mail): bool {
        return $mail->hasTo('staff.one@example.test')
            && $mail->hasReplyTo('alex@example.test')
            && $mail->hasSubject('Spontaneous application: Alex Taylor')
            && count($mail->attachments()) === 2
            && array_column($mail->files, 'name') === ['alex-cv.pdf', 'letter.docx']
            && str_contains($mail->render(), 'Ten years in B2B sales');
    });
});

it('sends a spontaneous application without a phone number or a cover letter', function (): void {
    fillCareers(Livewire::test(ApplicationForm::class), careersApplication(['phone' => '']))->call('submit')->assertHasNoErrors()->assertSet('sent', true);

    Mail::assertSent(CareersApplicationReceived::class, fn (CareersApplicationReceived $mail): bool => count($mail->attachments()) === 1 && str_contains($mail->render(), 'Phone: Not given'));
});

it('validates the spontaneous application', function (array $overrides, string $field): void {
    fillCareers(Livewire::test(ApplicationForm::class), careersApplication($overrides))->call('submit')->assertHasErrors($field);

    Mail::assertNothingSent();
})->with([
    'no name' => [['name' => ''], 'name'],
    'bad email' => [['email' => 'not-an-email'], 'email'],
    'bad phone' => [['phone' => 'call me maybe'], 'phone'],
    'no message' => [['details' => ''], 'details'],
    'short message' => [['details' => 'Hi'], 'details'],
    'no CV' => [['cv' => null], 'cv'],
    'CV of the wrong type' => [['cv' => UploadedFile::fake()->create('cv.exe', 10, 'application/x-msdownload')], 'cv'],
    'CV too big' => [['cv' => UploadedFile::fake()->create('cv.pdf', 6000, 'application/pdf')], 'cv'],
    'cover letter of the wrong type' => [['coverLetter' => UploadedFile::fake()->create('letter.html', 10, 'text/html')], 'coverLetter'],
    'privacy not ticked' => [['privacy' => false], 'privacy'],
]);

it('emails a channel partner application, with a CV when there is one', function (): void {
    fillCareers(Livewire::test(PartnerForm::class), partnerApplication(['cv' => UploadedFile::fake()->create('priya-cv.pdf', 100, 'application/pdf')]))
        ->call('submit')
        ->assertHasNoErrors()
        ->assertSet('sent', true)
        ->assertSet('territory', '');

    Mail::assertSent(ChannelPartnerApplicationReceived::class, function (ChannelPartnerApplicationReceived $mail): bool {
        $text = $mail->render();

        return $mail->hasTo('staff.one@example.test')
            && $mail->hasReplyTo('priya@example.test')
            && $mail->hasSubject('Channel partner application: Priya Shah')
            && count($mail->attachments()) === 1
            && str_contains($text, 'Country and preferred territory: Ireland, the whole island')
            && str_contains($text, 'LinkedIn: https://www.linkedin.com/in/priya-example')
            && str_contains($text, 'Phone: Not given');
    });
});

it('sends a channel partner application without a CV or a LinkedIn profile', function (): void {
    fillCareers(Livewire::test(PartnerForm::class), partnerApplication(['linkedin' => '']))->call('submit')->assertHasNoErrors()->assertSet('sent', true);

    Mail::assertSent(ChannelPartnerApplicationReceived::class, fn (ChannelPartnerApplicationReceived $mail): bool => $mail->attachments() === [] && str_contains($mail->render(), 'LinkedIn: Not given'));
});

it('validates the channel partner application', function (array $overrides, string $field): void {
    fillCareers(Livewire::test(PartnerForm::class), partnerApplication($overrides))->call('submit')->assertHasErrors($field);

    Mail::assertNothingSent();
})->with([
    'no name' => [['name' => ''], 'name'],
    'bad email' => [['email' => 'nope'], 'email'],
    'no territory' => [['territory' => ''], 'territory'],
    'no occupation' => [['occupation' => ''], 'occupation'],
    'no networks' => [['networks' => ''], 'networks'],
    'no experience' => [['experience' => ''], 'experience'],
    'no introduction' => [['introduction' => ''], 'introduction'],
    'LinkedIn not https' => [['linkedin' => 'http://www.linkedin.com/in/x'], 'linkedin'],
    'LinkedIn not an address' => [['linkedin' => 'priya'], 'linkedin'],
    'CV of the wrong type' => [['cv' => UploadedFile::fake()->create('cv.zip', 10, 'application/zip')], 'cv'],
    'privacy not ticked' => [['privacy' => false], 'privacy'],
]);

it('pretends to send when the hidden field is filled and sends nothing', function (): void {
    fillCareers(Livewire::test(ApplicationForm::class), careersApplication(['website' => 'https://spam.example']))->call('submit')->assertSet('sent', true);
    fillCareers(Livewire::test(PartnerForm::class), partnerApplication(['website' => 'https://spam.example']))->call('submit')->assertSet('sent', true);

    Mail::assertNothingSent();
});

it('stops one address sending more than five applications an hour, on each form separately', function (): void {
    foreach (range(1, 5) as $ignored) {
        fillCareers(Livewire::test(ApplicationForm::class), careersApplication())->call('submit')->assertSet('sent', true);
    }

    fillCareers(Livewire::test(ApplicationForm::class), careersApplication())->call('submit')->assertSet('sent', false)->assertHasErrors('form');

    // The partner form has its own limit.
    fillCareers(Livewire::test(PartnerForm::class), partnerApplication())->call('submit')->assertHasNoErrors()->assertSet('sent', true);
});

it('does not pretend to send when no valid recipient is set', function (): void {
    config()->set('store.order_notification_emails', '');
    config()->set('store.enquiry_email', 'TBC');

    fillCareers(Livewire::test(ApplicationForm::class), careersApplication())->call('submit')->assertSet('sent', false)->assertHasErrors('form');

    Mail::assertNothingSent();
});

it('cleans the name a file is attached under', function (): void {
    expect(UploadedFileAttachments::safeName('..\\..\\evil/../CV (final) <1>.pdf'))->toBe('CV _final_ _1_.pdf')
        ->and(UploadedFileAttachments::safeName('***'))->toBe('_')
        ->and(UploadedFileAttachments::safeName(''))->toBe('attachment');
});

it('strips line breaks from the name in the subject so it cannot add mail headers', function (): void {
    fillCareers(Livewire::test(ApplicationForm::class), careersApplication(['name' => "Alex\r\nBcc: spy@example.test"]))->call('submit')->assertHasNoErrors();

    Mail::assertSent(CareersApplicationReceived::class, fn (CareersApplicationReceived $mail): bool => $mail->hasSubject('Spontaneous application: Alex Bcc: spy@example.test'));
});

it('uses UK English and no em dashes in its copy', function (): void {
    $text = strip_tags((string) file_get_contents(resource_path('views/pages/careers.blade.php')));

    expect($text)->not->toContain('—')->and($text)->not->toMatch('/\b(organization|program|center|color|behavior)\b/i');
});
