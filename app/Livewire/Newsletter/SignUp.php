<?php

declare(strict_types=1);

namespace App\Livewire\Newsletter;

use App\Models\NewsletterSubscriber;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Component;

/**
 * The newsletter sign-up in the footer, under Company. It keeps the address (lower case, once) and shows a thank-you. An address that is
 * already on the list gets the same thank-you, so the form never says who has signed up. Spam: a hidden field that people never fill in,
 * and a limit on how many sign-ups one IP address can make. Nothing is emailed yet.
 */
final class SignUp extends Component
{
    private const int MAX_ATTEMPTS = 5;

    private const int WINDOW_SECONDS = 3600;

    public string $email = '';

    /** Honeypot. Hidden from people; a bot that fills every field fills this too. */
    public string $website = '';

    public bool $subscribed = false;

    public function subscribe(): void
    {
        $this->subscribed = false;

        // A space typed or pasted around the address is not part of it.
        $this->email = trim($this->email);

        $this->validate(
            ['email' => ['required', 'email:rfc', 'max:255']],
            [],
            ['email' => 'email address'],
        );

        // A bot filled the hidden field: look like success, keep nothing.
        if ($this->website !== '') {
            $this->finish();

            return;
        }

        $key = 'newsletter:'.request()->ip();

        if (RateLimiter::tooManyAttempts($key, self::MAX_ATTEMPTS)) {
            $this->addError('email', 'Too many sign-ups from here just now. Please try again later.');

            return;
        }

        RateLimiter::hit($key, self::WINDOW_SECONDS);

        NewsletterSubscriber::query()->firstOrCreate(['email' => mb_strtolower(trim($this->email))]);

        $this->finish();
    }

    private function finish(): void
    {
        $this->reset('email', 'website');
        $this->subscribed = true;
    }

    public function render(): View
    {
        return view('livewire.newsletter.sign-up');
    }
}
