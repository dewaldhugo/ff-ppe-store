<?php

declare(strict_types=1);

namespace App\Domain\Seo\Sitemap;

use App\Domain\Seo\CanonicalUrl;
use Carbon\CarbonInterface;
use RuntimeException;
use XMLWriter;

/**
 * Writes the sitemap index and its children as static files, each one atomically: the XML goes to a temporary file in the
 * same folder and is renamed over the live name, so a crawler never fetches half a file. The children go first and the
 * index last (it only names files that already exist); files of an earlier run that this run does not make (a products
 * file the catalogue no longer needs) are removed at the end.
 */
final class SitemapWriter
{
    private const string NAMESPACE = 'http://www.sitemaps.org/schemas/sitemap/0.9';

    public function __construct(private readonly CanonicalUrl $canonicals) {}

    public function write(SitemapSet $set, string $directory): void
    {
        $children = [];

        foreach ($set->files as $file => $entries) {
            $this->put($directory.'/'.$file, $this->urlset($entries));
            $children[$file] = $set->lastModified($file);
        }

        $this->put($directory.'/sitemap.xml', $this->index($children));

        foreach (glob($directory.'/sitemaps/*.xml') ?: [] as $path) {
            if (! isset($set->files['sitemaps/'.basename($path)])) {
                @unlink($path);
            }
        }
    }

    /**
     * @param  list<SitemapEntry>  $entries
     */
    public function urlset(array $entries): string
    {
        $xml = $this->open('urlset');

        foreach ($entries as $entry) {
            $xml->startElement('url');
            $xml->writeElement('loc', $entry->url);
            $xml->writeElement('lastmod', $entry->lastModified->toAtomString());
            $xml->endElement();
        }

        return $this->close($xml);
    }

    /**
     * @param  array<string, ?CarbonInterface>  $children  file name => newest lastmod of its entries
     */
    public function index(array $children): string
    {
        $xml = $this->open('sitemapindex');

        foreach ($children as $file => $lastModified) {
            // An empty child sitemap is not worth listing.
            if ($lastModified === null) {
                continue;
            }

            $xml->startElement('sitemap');
            $xml->writeElement('loc', $this->canonicals->forPath('/'.$file));
            $xml->writeElement('lastmod', $lastModified->toAtomString());
            $xml->endElement();
        }

        return $this->close($xml);
    }

    private function open(string $root): XMLWriter
    {
        $xml = new XMLWriter;
        $xml->openMemory();
        $xml->setIndent(true);
        $xml->startDocument('1.0', 'UTF-8');
        $xml->startElement($root);
        $xml->writeAttribute('xmlns', self::NAMESPACE);

        return $xml;
    }

    private function close(XMLWriter $xml): string
    {
        $xml->endElement();
        $xml->endDocument();

        return $xml->outputMemory();
    }

    private function put(string $path, string $contents): void
    {
        $directory = dirname($path);

        if (! is_dir($directory) && ! mkdir($directory, 0775, true) && ! is_dir($directory)) {
            throw new RuntimeException("Cannot create {$directory}.");
        }

        $temporary = $path.'.'.bin2hex(random_bytes(4)).'.tmp';

        if (file_put_contents($temporary, $contents) === false) {
            throw new RuntimeException("Cannot write {$temporary}.");
        }

        if (! rename($temporary, $path)) {
            @unlink($temporary);

            throw new RuntimeException("Cannot move {$temporary} to {$path}.");
        }
    }
}
