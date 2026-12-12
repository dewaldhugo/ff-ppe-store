<?php

declare(strict_types=1);

namespace App\Domain\Content;

use App\Models\AboutPageContent;
use App\Support\Store;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * The words of the About page. Staff edit them in the admin (Website Content, About page): a heading and a text written in
 * Markdown, kept in `about_page_contents`. While nothing has been saved the standard words below are shown, so the page is never
 * empty. The Markdown is turned into HTML with raw HTML stripped and unsafe links (javascript:, data:) refused, so whatever is
 * typed can never add a script to the page.
 */
final class AboutContent
{
    public const string DEFAULT_HEADING = 'About Frontline Safety Gear';

    /** @return array{heading: string, body: string} */
    public function get(): array
    {
        $saved = $this->saved();

        return $saved === null
            ? $this->defaults()
            : ['heading' => $saved->heading, 'body' => $saved->body];
    }

    /** @return array{heading: string, body: string} */
    public function defaults(): array
    {
        $email = Store::email();
        $emailLink = Store::emailHref() === null ? $email : '['.$email.']('.Store::emailHref().')';
        $phone = Store::phone();
        $phoneLink = Store::phoneHref() === null ? $phone : '['.$phone.']('.Store::phoneHref().')';
        $register = route('register', absolute: false);
        $wearTrials = route('wear-trials', absolute: false);

        $body = <<<MD
## Your Frontline. Our Priority.

Frontline began in 2020 as a specialist safety footwear supplier. Our customers kept asking for the same thing: one dependable source for everything their teams wear on site. So we grew into head-to-toe protection, covering safety footwear, workwear, PPE and accessories from brands such as Safety Jogger, Helly Hansen, Hi-Tec and Amblers.

Today we supply businesses across the UK and EU, from small contractors to teams of hundreds. Many of our customers have stayed with us for years, because we treat every account as a long-term relationship.

## What working with us looks like

- **One supplier, the full range.** Footwear, apparel, PPE and accessories from a single trade account.
- **Wear trials.** Your team tries the product before you commit to an order.
- **Fair bulk pricing.** Rates built around how much you buy, not a one-size list price.
- **Support when you need it.** A named contact who knows your account.

## Why it matters

Safety kit only works if people actually wear it. We help you choose protection that fits properly, is comfortable for a full shift and meets the standards your sites require, so your people stay safe and your orders stay simple.

## Talk to us

[Open a trade account]({$register}) or [arrange a wear trial]({$wearTrials}): {$emailLink} or {$phoneLink}.
MD;

        return ['heading' => self::DEFAULT_HEADING, 'body' => $body];
    }

    /** The text as HTML: raw HTML in it is stripped and unsafe links are refused. */
    public static function html(string $markdown): string
    {
        return (string) Str::markdown($markdown, ['html_input' => 'strip', 'allow_unsafe_links' => false]);
    }

    private function saved(): ?AboutPageContent
    {
        if (! Schema::hasTable('about_page_contents')) {
            return null;
        }

        return AboutPageContent::query()->orderBy('id')->first();
    }
}
