<?php

declare(strict_types=1);

namespace App\Domain\Catalogue\Seo;

use App\Support\Store;

/**
 * schema.org Organization and WebSite markup for the home page: who the store
 * is, and the search box Google can offer against /search (a "sitelinks
 * search box"). Shown once, on the home page only.
 */
final class SiteStructuredData
{
    /**
     * @return array<string, mixed>
     */
    public function build(): array
    {
        return [
            '@context' => 'https://schema.org',
            '@graph' => [
                [
                    '@type' => 'Organization',
                    'name' => Store::name(),
                    'url' => url('/'),
                    'logo' => asset('images/frontline-logo.png'),
                    'contactPoint' => [
                        '@type' => 'ContactPoint',
                        'telephone' => Store::phone(),
                        'email' => Store::email(),
                        'contactType' => 'customer service',
                        'areaServed' => 'GB',
                    ],
                ],
                [
                    '@type' => 'WebSite',
                    'name' => Store::name(),
                    'url' => url('/'),
                    'potentialAction' => [
                        '@type' => 'SearchAction',
                        'target' => [
                            '@type' => 'EntryPoint',
                            'urlTemplate' => route('search').'?q={search_term_string}',
                        ],
                        'query-input' => 'required name=search_term_string',
                    ],
                ],
            ],
        ];
    }

    public function toJson(): string
    {
        return json_encode(
            $this->build(),
            JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP,
        );
    }
}
