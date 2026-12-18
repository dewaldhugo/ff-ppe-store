<?php

declare(strict_types=1);

use App\Livewire\Newsletter\SignUp;
use App\Models\NewsletterSubscriber;
use Livewire\Livewire;

// The newsletter sign-up in the footer, under Company: it keeps the email address and shows a thank-you. Nothing is sent yet.

it('has the sign-up alone in the fourth footer column, with Company above Legal in the fifth', function (): void {
    $html = $this->get(route('about'))->assertOk()->getContent();

    preg_match('#<footer.*?</footer>#s', $html, $footer);

    $newsletter = (int) strpos($footer[0], 'data-newsletter');
    $company = (int) strpos($footer[0], '<nav aria-labelledby="footer-company"');
    $legal = (int) strpos($footer[0], 'id="footer-legal"');

    // Its own column, before Company; Company then sits directly above Legal in the next one.
    expect($newsletter)->toBeGreaterThan((int) strpos($footer[0], 'id="footer-service"'))->and($newsletter)->toBeLessThan($company)
        ->and($company)->toBeLessThan($legal)
        ->and(substr($footer[0], $newsletter, $company - $newsletter))->not->toContain('footer-company')
        ->and($footer[0])->toContain('for="newsletter-email"')->toContain('data-newsletter-email')->toContain('data-newsletter-submit');
});

it('keeps the email address and shows the thank-you', function (): void {
    Livewire::test(SignUp::class)
        ->set('email', 'Buyer@Example.test')
        ->call('subscribe')
        ->assertHasNoErrors()
        ->assertSet('subscribed', true)
        ->assertSet('email', '')
        ->assertSee('Thank you, you are on the list')
        ->assertSeeHtml('data-newsletter-success');

    expect(NewsletterSubscriber::query()->pluck('email')->all())->toBe(['buyer@example.test']);
});

it('keeps an address once, and thanks a second sign-up the same way', function (): void {
    foreach (['a@example.test', 'A@EXAMPLE.TEST '] as $email) {
        Livewire::test(SignUp::class)->set('email', $email)->call('subscribe')->assertSet('subscribed', true);
    }

    expect(NewsletterSubscriber::query()->count())->toBe(1);
});

it('refuses an empty or invalid address and keeps nothing', function (string $email): void {
    Livewire::test(SignUp::class)->set('email', $email)->call('subscribe')->assertHasErrors(['email'])->assertSet('subscribed', false);

    expect(NewsletterSubscriber::query()->count())->toBe(0);
})->with(['', 'not-an-email', 'a@']);

it('looks like success to a bot that fills the hidden field, and keeps nothing', function (): void {
    Livewire::test(SignUp::class)->set('email', 'bot@example.test')->set('website', 'https://spam.test')->call('subscribe')->assertSet('subscribed', true);

    expect(NewsletterSubscriber::query()->count())->toBe(0);
});

it('limits the sign-ups from one address', function (): void {
    foreach (range(1, 5) as $i) {
        Livewire::test(SignUp::class)->set('email', "person{$i}@example.test")->call('subscribe')->assertSet('subscribed', true);
    }

    Livewire::test(SignUp::class)->set('email', 'one-too-many@example.test')->call('subscribe')->assertHasErrors(['email'])->assertSet('subscribed', false);

    expect(NewsletterSubscriber::query()->count())->toBe(5);
});
