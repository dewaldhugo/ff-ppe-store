<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use Illuminate\Http\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Serves the sitemap files `seo:sitemaps` wrote (/sitemap.xml and /sitemaps/{name}.xml). Nothing is built on a request: a
 * file that is not there is a 404.
 */
final class SitemapController
{
    public function index(): BinaryFileResponse|Response
    {
        return $this->serve('sitemap.xml');
    }

    public function show(string $name): BinaryFileResponse|Response
    {
        return $this->serve('sitemaps/'.$name.'.xml');
    }

    private function serve(string $file): BinaryFileResponse|Response
    {
        $path = rtrim((string) config('seo.sitemap.directory'), '/\\').'/'.$file;

        abort_unless(is_file($path), 404);

        return response()->file($path, [
            'Content-Type' => 'application/xml; charset=UTF-8',
            'Cache-Control' => 'public, max-age=3600',
        ]);
    }
}
