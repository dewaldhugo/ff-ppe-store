<?php

declare(strict_types=1);

use App\Support\Store;

beforeEach(function (): void {
    config()->set('store.name', 'Frontline Safety Gear');
    config()->set('store.legal_name', 'Frontline Holdings Ltd');
    config()->set('store.company_number', '13184904');
    config()->set('store.registered_office', '1 Example Street, London, EC1A 1AA');
    config()->set('store.address', 'TBC');
    config()->set('store.vat_number', 'GB123456789');
    config()->set('store.phone', 'TBC');
    config()->set('store.email', 'TBC');
});

function footer(string $html): string
{
    preg_match('#<footer.*?</footer>#s', $html, $footer);

    return $footer[0];
}

it('has only the copyright and company number lines in the lower footer, hardcoded, with no TBC placeholders', function (): void {
    foreach (['legal_name', 'company_number', 'registered_office', 'vat_number'] as $key) {
        config()->set('store.'.$key, 'TBC');
    }

    $footer = footer($this->get(route('shop'))->getContent());

    preg_match('#<div class="border-t border-white/20">(.*?)</div>#s', $footer, $lower);

    // The wording is fixed: the client's company name, the year 2021 and the company number, whatever the
    // date, the config or the .env say.
    preg_match_all('#<p[^>]*>(.*?)</p>#s', $lower[1], $lines);

    expect(array_map(fn (string $line): string => trim(html_entity_decode(strip_tags($line))), $lines[1]))
        ->toBe(['Copyright © Frontline Holdings Ltd. 2021. All rights reserved.', 'Company Registration Number: 13184904.'])
        ->and($lower[1])->toContain('data-copyright')
        ->and($lower[1])->toContain('data-company-number')
        ->and($lower[1])->not->toContain('TBC')
        ->and($footer)->not->toContain('data-disclosure')
        ->and($footer)->not->toContain('data-business-notice')
        ->and($footer)->not->toContain('registered in England and Wales');
});

it('reads every identity value from config, with TBC as the default', function (): void {
    // The shipped defaults, whatever this machine's .env says.
    $defaults = (function (): array {
        $file = require config_path('store.php');

        return array_keys($file);
    })();

    expect($defaults)->toBe(['name', 'legal_name', 'company_number', 'registered_office', 'address', 'vat_number', 'phone', 'email', 'enquiry_email', 'ppe_health_check_url', 'order_notification_emails', 'invoice', 'bank', 'delivery', 'returns', 'markets', 'eu_delivery', 'noindex', 'require_email_verification'])
        ->and(file_get_contents(config_path('store.php')))->not->toContain("'Frontline Safety Gear'");

    $example = (string) file_get_contents(base_path('.env.example'));

    foreach (['STORE_NAME', 'STORE_LEGAL_NAME', 'STORE_COMPANY_NUMBER', 'STORE_REGISTERED_OFFICE', 'STORE_VAT_NUMBER'] as $key) {
        expect($example)->toContain($key.'=TBC');
    }
});

it('has the footer columns with the right links', function (): void {
    $footer = footer($this->get(route('shop'))->getContent());

    $columns = [
        'Customer service' => ['Contact' => 'contact', 'Delivery Information' => 'delivery', 'Returns and Refunds' => 'returns'],
        'Company' => ['About' => 'about', 'Careers &amp; Partnerships' => 'careers'],
        'Legal' => ['Terms and Conditions' => 'terms', 'Privacy Policy' => 'privacy', 'Cookie Policy' => 'cookies', 'Accessibility Statement' => 'accessibility'],
    ];

    foreach ($columns as $heading => $links) {
        preg_match('#<h2[^>]*>'.preg_quote($heading, '#').'</h2>(.*?)</nav>#s', $footer, $column);

        expect($column)->not->toBeEmpty($heading);

        foreach ($links as $label => $route) {
            expect($column[1])->toContain('href="'.route($route).'"')->toContain('>'.$label.'</a>');
        }
    }

    // Products: the top-level categories, the same source as the menu.
    preg_match('#<h2[^>]*>Products</h2>(.*?)</nav>#s', $footer, $products);

    expect($products[1])->toContain('href="'.route('category', 'safety-footwear').'"')
        ->and($products[1])->toContain('href="'.route('category', 'non-safety-footwear').'"')
        // Children belong in the menu, not the footer.
        ->and($products[1])->not->toContain('href="'.route('category', 'safety-footwear/safety-boots').'"')
        ->and($products[1])->not->toContain('href="'.route('category', 'non-safety-footwear/wellingtons').'"');
});

it('links to the videos page under the product categories', function (): void {
    $footer = footer($this->get(route('shop'))->getContent());

    preg_match('#<h2[^>]*>Products</h2>(.*?)</nav>#s', $footer, $products);

    expect($products[1])->toContain('data-footer-videos')->toContain('href="'.route('videos').'"')->toContain('>Videos</a>')
        ->and(strpos($products[1], 'data-footer-categories'))->toBeLessThan(strpos($products[1], 'data-footer-videos'));
});

it('uses the white logo on the brand-charcoal footer', function (): void {
    $footer = footer($this->get(route('shop'))->getContent());

    preg_match('#<a href="'.preg_quote(route('home'), '#').'"[^>]*data-footer-logo.*?</a>#s', $footer, $logo);

    expect($footer)->toContain('bg-brand-charcoal')->not->toContain('bg-brand-blue')
        ->and($logo[0])->toContain(asset('images/frontline-logo-white.png'))
        ->and($logo[0])->not->toContain('frontline-logo.png');
});

it('shows the customer address in the footer', function (): void {
    config()->set('store.address', '7 Lynnwood Court, Priestlands Place, Lymington, Hampshire, SO41 9GA');

    $footer = footer($this->get(route('shop'))->getContent());

    preg_match('#<address[^>]*>(.*?)</address>#s', $footer, $address);

    expect($address[1])->toBe('7 Lynnwood Court, Priestlands Place, Lymington, Hampshire, SO41 9GA')
        ->and(Store::contactAddress())->toBe('7 Lynnwood Court, Priestlands Place, Lymington, Hampshire, SO41 9GA')
        ->and($footer)->not->toContain('Registered office');
});

it('fixes the address, phone and email in config/store.php, with no environment variable', function (): void {
    $file = require config_path('store.php');
    $source = (string) file_get_contents(config_path('store.php'));

    expect($file['address'])->toBe('7 Lynnwood Court, Priestlands Place, Lymington, Hampshire, SO41 9GA')
        ->and($file['phone'])->toBe('+44 7557 687679')
        ->and($file['email'])->toBe('info@frontlinesafetygear.com')
        ->and($file['enquiry_email'])->toBe(env('STORE_ENQUIRY_EMAIL') ?: 'info@frontlinesafetygear.com')
        ->and($source)->not->toContain('STORE_ADDRESS')
        ->and($source)->not->toContain('STORE_PHONE')
        ->and($source)->not->toContain("env('STORE_EMAIL'");

    foreach (['.env.example', '.env.production.example'] as $example) {
        $text = (string) file_get_contents(base_path($example));

        expect($text)->not->toContain('STORE_ADDRESS=')->not->toContain('STORE_PHONE=')->not->toContain('STORE_EMAIL=');
    }
});

it('shows the payment badges in the footer, next to the copyright: Stripe, Visa, Mastercard and American Express', function (): void {
    $html = $this->get(route('about'))->assertOk()->getContent();

    preg_match('#<footer.*?</footer>#s', $html, $footer);
    preg_match('#<ul[^>]*data-footer-payments[^>]*>.*?</ul>#s', $footer[0] ?? '', $list);
    preg_match_all('#<img[^>]*data-payment-badge="([a-z]+)"[^>]*>#', $list[0] ?? '', $badges, PREG_SET_ORDER);

    expect($list[0] ?? '')->toContain('aria-label="Accepted payment methods"')
        ->and(array_column($badges, 1))->toBe(['stripe', 'visa', 'mastercard', 'amex'])
        ->and(strpos($footer[0], 'data-copyright'))->toBeLessThan(strpos($footer[0], 'data-footer-payments'));

    foreach ($badges as [$tag, $name]) {
        expect($tag)->toContain('src="'.asset('images/payments/badge-'.$name.'.svg').'"')->toContain('width="54"')->toContain('height="34"')->toMatch('#alt="[^"]+"#')
            ->and(is_file(public_path('images/payments/badge-'.$name.'.svg')))->toBeTrue();
    }
});

it('lays the footer out in two columns on a phone, with the contact block across the top, and five from lg', function (): void {
    $html = $this->get(route('about'))->assertOk()->getContent();

    preg_match('#<footer.*?</footer>#s', $html, $footer);
    preg_match('#<div class="mx-auto[^"]*grid[^"]*"#', $footer[0] ?? '', $grid);
    preg_match('#<div class="([^"]*)"[^>]*>\s*<a[^>]*data-footer-logo#s', $footer[0] ?? '', $brand);

    expect($grid[0] ?? '')->toContain('grid-cols-2')->toContain('lg:grid-cols-5')->toContain('py-8')->toContain('gap-y-8')
        ->and($brand[1] ?? '')->toContain('col-span-2')->toContain('lg:col-span-1');

    // All four link groups are still there, each with its heading.
    foreach (['footer-products', 'footer-service', 'footer-company', 'footer-legal'] as $id) {
        expect($footer[0])->toContain('id="'.$id.'"');
    }
});
