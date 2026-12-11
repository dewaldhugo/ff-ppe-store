<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Domain\Catalogue\Seo\SitemapGenerator;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cache;

final class SitemapController
{
    public function __invoke(SitemapGenerator $generator): Response
    {
        $xml = Cache::remember('sitemap.xml', now()->addHour(), fn (): string => $generator->toXml());

        return response($xml, 200, ['Content-Type' => 'application/xml']);
    }
}
