<?php

declare(strict_types=1);

namespace App\Domain\Content;

use App\Models\AboutPageContent;
use App\Support\Store;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * The words of the About page. Staff edit them in the admin (Website Content, About page): a heading and a text written in
 * Markdown, kept in `about_page_contents`. While nothing has been saved the standard words below are shown, so the page is never
 * empty. The text may also contain HTML. It is cleaned before it is shown: only the tags and attributes in ALLOWED_TAGS and
 * ALLOWED_ATTRIBUTES stay, scripts, styles, frames and forms are removed with their content, event attributes are dropped and
 * unsafe links (javascript:, data:) are refused, so whatever is typed can never add a script to the page.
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

    private const array ALLOWED_TAGS = [
        'p', 'br', 'hr', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'ul', 'ol', 'li', 'strong', 'b', 'em', 'i', 'u', 'a', 'blockquote',
        'img', 'table', 'thead', 'tbody', 'tr', 'th', 'td', 'div', 'span', 'code', 'pre', 'small', 'sub', 'sup',
        'section', 'header', 'footer', 'article', 'figure', 'figcaption', 'svg', 'g', 'path', 'circle', 'rect', 'line', 'polyline', 'polygon',
    ];

    private const array ALLOWED_ATTRIBUTES = ['href', 'title', 'target', 'rel', 'src', 'alt', 'width', 'height', 'class', 'colspan', 'rowspan', 'loading',
        'viewbox', 'fill', 'stroke', 'stroke-width', 'stroke-linecap', 'stroke-linejoin', 'd', 'cx', 'cy', 'r', 'x', 'y', 'points', 'aria-hidden'];

    private const array REMOVED_WITH_CONTENT = ['script', 'style', 'iframe', 'object', 'embed', 'form', 'input', 'button', 'textarea', 'select', 'link', 'meta', 'base', 'math', 'noscript', 'template'];

    /**
     * A text that starts with a tag is HTML and is only cleaned: Markdown would turn its indented lines into code blocks and
     * break it at every blank line. Any other text is Markdown turned into HTML, then cleaned.
     */
    public static function isHtml(string $text): bool
    {
        return str_starts_with(ltrim($text), '<');
    }

    /** The text as HTML, cleaned of anything that could run a script. */
    public static function html(string $text): string
    {
        $html = self::isHtml($text)
            ? self::withoutBladeSyntax($text)
            : (string) Str::markdown($text, ['html_input' => 'allow', 'allow_unsafe_links' => false]);

        return self::clean($html);
    }

    /** Markup pasted from a Blade view: its comments are dropped and {{ route('name') }} becomes that page's path. */
    private static function withoutBladeSyntax(string $html): string
    {
        $html = (string) preg_replace('/\{\{--.*?--\}\}/s', '', $html);

        return (string) preg_replace_callback(
            '/\{\{\s*route\(\s*[\'"]([\w.\-]+)[\'"]\s*\)\s*\}\}/',
            fn (array $match): string => Route::has($match[1]) ? route($match[1], absolute: false) : '#',
            $html,
        );
    }

    private static function clean(string $html): string
    {
        if (trim($html) === '') {
            return '';
        }

        $document = new \DOMDocument;
        $previous = libxml_use_internal_errors(true);
        $document->loadHTML('<?xml encoding="utf-8"?><body>'.$html.'</body>', LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        $body = $document->getElementsByTagName('body')->item(0);

        if ($body === null) {
            return '';
        }

        self::cleanChildren($body);

        $out = '';

        foreach ($body->childNodes as $child) {
            $out .= $document->saveHTML($child);
        }

        return $out;
    }

    private static function cleanChildren(\DOMNode $parent): void
    {
        foreach (iterator_to_array($parent->childNodes) as $node) {
            if ($node instanceof \DOMComment || $node instanceof \DOMProcessingInstruction) {
                $parent->removeChild($node);

                continue;
            }

            if (! $node instanceof \DOMElement) {
                continue;
            }

            $tag = strtolower($node->tagName);

            if (in_array($tag, self::REMOVED_WITH_CONTENT, true)) {
                $parent->removeChild($node);

                continue;
            }

            self::cleanChildren($node);

            if (! in_array($tag, self::ALLOWED_TAGS, true)) {
                while ($node->firstChild !== null) {
                    $parent->insertBefore($node->firstChild, $node);
                }

                $parent->removeChild($node);

                continue;
            }

            self::cleanAttributes($node);
        }
    }

    private static function cleanAttributes(\DOMElement $element): void
    {
        foreach (iterator_to_array($element->attributes) as $attribute) {
            $name = strtolower($attribute->name);
            $value = (string) preg_replace('/[\x00-\x20]+/', '', $attribute->value);

            $unsafeAddress = in_array($name, ['href', 'src'], true) && ! preg_match('#^(https?:|mailto:|tel:|/|\#|\?)#i', $value) && preg_match('/^[a-z][a-z0-9+.\-]*:/i', $value);

            if (! in_array($name, self::ALLOWED_ATTRIBUTES, true) || $unsafeAddress) {
                $element->removeAttribute($attribute->name);
            }
        }

        if (strtolower($element->getAttribute('target')) === '_blank') {
            $element->setAttribute('rel', 'noopener noreferrer');
        }
    }

    private function saved(): ?AboutPageContent
    {
        if (! Schema::hasTable('about_page_contents')) {
            return null;
        }

        return AboutPageContent::query()->orderBy('id')->first();
    }
}
