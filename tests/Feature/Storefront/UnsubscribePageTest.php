<?php

declare(strict_types=1);

it('shows the address and confirms the unsubscribe', function (): void {
    $html = $this->get(route('unsubscribe', ['email' => 'jo@example.com']))->assertOk()->getContent();

    expect($html)->toContain('Email: jo@example.com')->toContain('You have been successfully unsubscribed.')
        ->and($html)->toContain('<meta name="robots" content="noindex, nofollow">');
});

it('escapes the address, and copes with none or a list', function (): void {
    $html = $this->get(route('unsubscribe', ['email' => '<script>alert(1)</script>']))->assertOk()->getContent();

    expect($html)->not->toContain('<script>alert(1)</script>')->toContain('&lt;script&gt;');

    $this->get(route('unsubscribe'))->assertOk()->assertSee('You have been successfully unsubscribed.')->assertDontSee('Email:');
    $this->get(route('unsubscribe', ['email' => ['a', 'b']]))->assertOk()->assertDontSee('Email:');
});

it('has the two email images in public/email', function (): void {
    expect(public_path('email/ppe-requirements.jpg'))->toBeFile()
        ->and(public_path('email/logo-white.png'))->toBeFile();
});
