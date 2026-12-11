<?php

declare(strict_types=1);

namespace App\Domain\Catalogue\Seo;

/**
 * schema.org BreadcrumbList markup, built from the same breadcrumb trail the
 * page already shows. A "Home" crumb is always added first: the visible
 * trails never repeat it (the logo and menu already link home), but the
 * markup should start from the root. A crumb with a null url is the current
 * page: $currentUrl is used for it.
 */
final class BreadcrumbStructuredData
{
    /**
     * @param  list<array{name: string, url: string|null}>  $crumbs
     * @return array<string, mixed>
     */
    public function build(array $crumbs, string $currentUrl): array
    {
        $items = [['name' => 'Home', 'url' => route('home')], ...$crumbs];

        $elements = [];

        foreach ($items as $index => $crumb) {
            $elements[] = [
                '@type' => 'ListItem',
                'position' => $index + 1,
                'name' => $crumb['name'],
                'item' => $crumb['url'] ?? $currentUrl,
            ];
        }

        return [
            '@context' => 'https://schema.org',
            '@type' => 'BreadcrumbList',
            'itemListElement' => $elements,
        ];
    }

    /**
     * @param  list<array{name: string, url: string|null}>  $crumbs
     */
    public function toJson(array $crumbs, string $currentUrl): string
    {
        return json_encode(
            $this->build($crumbs, $currentUrl),
            JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP,
        );
    }
}
