# SEO: robots, canonicals, robots.txt and sitemaps

Read this before touching robots directives, canonicals, `robots.txt`, the sitemaps, `lastmod` or the content fingerprints.

## Robots directive (one source of truth)

`App\Domain\Seo\SeoRobots` decides; `SeoViewComposer` hands the result to the two page layouts (`components.layouts.storefront` and `.checkout`), which print it. No view, component or Livewire page sets a robots tag.

| Where | Directive |
|---|---|
| Any environment other than `production` | `noindex, nofollow` on every page, and `X-Robots-Tag: noindex, nofollow` on every response (`AddRobotsHeader`) |
| Production: the route names in `config/seo.php` `noindex_routes` (search, request a quote, compare, login, register and the password pages, account, cart, checkout, favourites, unsubscribe) | `noindex, follow` |
| Production: an error page (the 404 view passes `:error="true"`) | `noindex, follow` |
| Production: everything else (home, static and policy pages, `/shop`, categories, `/brands`, brand pages, products, every `?page=N`, filtered or sorted listings) | `index, follow` |

The environment check is `app()->environment('production')` and nothing else. There is no flag: `STORE_NOINDEX` was removed because a setting that defaults to "closed" is the thing that was left on in production. A server whose `APP_ENV` is not exactly `production` is closed to search engines, so check `APP_ENV` first when pages vanish from the index.

Filtered and sorted listings are `index, follow` with a canonical to the unfiltered listing (a noindex with a canonical to another URL sends conflicting signals). `/search` is always `noindex, follow`.

## Canonicals

`App\Domain\Seo\CanonicalUrl` builds every canonical from `config('app.url')`, never from the request host: absolute, https, no trailing slash. Set `APP_URL=https://frontlinesafetygear.com` in production.

- Product (with or without `?colour=`): the clean product URL.
- Category or brand listing: the unfiltered URL; `page` is kept when above 1 (`?page=2` points at itself, never at page 1; `?page=1` is the plain URL). A filter on page 3 gives `?page=3`.
- `/shop`, `/brands` and the static pages are not paginated: any query string gives the clean URL.
- `/search` keeps its query (it is noindex anyway).
- A page that passes none gets its own URL without the query string.
- A page past the last one (`?page=99`) is a 404 on the three listings (category, brand, search), so it never becomes an empty indexable page. A Livewire update is left alone. Tests make a second page with `config('store.listing_per_page')` (a seam; it is set nowhere else), because the fixture catalogue has 8 products.

## robots.txt

A route (`RobotsTxtController`), answered per environment. `public/robots.txt` must not exist. Production disallows `/admin`, `/horizon`, `/cart`, `/checkout`, `/account`, `/login`, `/search$`, `/search?`, `/compare` and `/request-a-quote`, and names the sitemap. It never disallows products, listings, `?page=` or `?colour=`: Google must fetch them to read their canonical. Every other environment: `Disallow: /`. A URL blocked in robots.txt cannot show its noindex tag, so pages already indexed under `/search` or `/compare` leave the index slowly.

## `lastmod` and the content fingerprint

`updated_at` is useless for `lastmod` because the import touches every row. `seo_fingerprints` (a table of its own, keyed by morph type and id, so no Lunar table gains a column) holds a hash of what a searcher sees and the date it last changed.

- The hash covers: name, description (tags and whitespace removed), brand, every price and compare price, whether each variant can be bought (not its stock count), the picture file names in order, the set of colour and size options, and whether the product is published. Text is trimmed and whitespace collapsed; lists are sorted where order has no meaning.
- `php artisan seo:fingerprint` recalculates in chunks and moves `content_modified_at` to now only when the hash changed. A product with no row yet gets its hash and `content_modified_at` = `created_at`, so the first run gives every product a stable date. It reads the tables, not model events, so a direct write by the import is seen. About 45 seconds for 4,700 products.
- Brand `lastmod` = newest product of its member brands; category `lastmod` = newest product in the category or any category below it; `/shop` and `/brands` = the newest of their children; static pages = `config('seo.static_pages')` (bump a date when you edit the page; the defaults are the dates of the last commit that touched each view).

## Sitemaps

`php artisan seo:sitemaps` writes static files to `storage/app/sitemaps` (`config('seo.sitemap.directory')`): `sitemap.xml` (the index) and `sitemaps/pages.xml`, `shop.xml`, `brands.xml`, `products-1.xml`, `products-2.xml`... (10,000 URLs a file). Each file is written to a temporary name and renamed, children first and the index last; files from an earlier run that this run does not make are removed. `SitemapController` serves them (`/sitemap.xml`, `/sitemaps/{name}.xml`); a file that does not exist is a 404, nothing is built on a request. Every `<url>` has `<loc>` and `<lastmod>` and no `changefreq` or `priority`.

`SitemapGuard` keeps a URL out unless it is on `APP_URL`, has no query string, fragment or trailing slash, is lower case, matches a real route, and that route is indexable under `SeoRobots`. Rejected URLs are listed by the command. The command refuses to replace the files when it finds no products (a search index that is down gives an error before anything is written).

The brand pages need Meilisearch (the brand directory counts products there), so `seo:sitemaps` fails while the index is down and leaves the old files in place.

## Schedule

`routes/console.php`: `seo:fingerprint` at 04:30 and 09:45 Europe/London, each followed (on success) by `seo:sitemaps`. The vendor imports run at 02:15 (Safety Jogger) and 07:20 (Footsure); the offsets leave time for their image queues. This does not depend on `VENDORSYNC_SCHEDULE_ENABLED`. The server cron must run `schedule:run`.

## Refreshing the sitemaps by hand

`php artisan seo:sitemaps` rewrites every file in `storage/app/sitemaps` from the current catalogue. Run it by hand whenever the catalogue changed and you do not want to wait for the 04:30 or 09:45 run: after a deploy, an import, `catalogue:remove-brands` or a bulk edit. Meilisearch must be up, or it fails and leaves the old files in place. Run `php artisan seo:fingerprint` first when product content changed, so `lastmod` moves for the products that really changed:

```bash
php artisan seo:fingerprint && php artisan seo:sitemaps
```

Check it with `curl -s https://frontlinesafetygear.com/sitemap.xml` (new `lastmod` dates on the entries whose content changed), then resubmit `sitemap.xml` in Search Console if you want Google to re-read it sooner. The index `lastmod` only moves when a file's content changed, so an unchanged date after a run is not a failure.

## Deploy (first release with this)

1. `.env`: `APP_ENV=production`, `APP_URL=https://frontlinesafetygear.com`. Delete `STORE_NOINDEX` (nothing reads it).
2. `php artisan migrate --force` (creates `seo_fingerprints`).
3. `public/robots.txt` is gone from the release. **Nginx:** the usual Laravel config has `location = /robots.txt { access_log off; log_not_found off; }`. That block answers for the path itself and never reaches PHP, so `/robots.txt` would be a 404. Delete it (or give it `try_files $uri /index.php?$query_string;`). Check that `location /` has `try_files $uri $uri/ /index.php?$query_string;` and that nothing special-cases `/sitemap.xml` or `/sitemaps/`.
4. Clear caches: `php artisan optimize:clear`, then `route:cache`, `config:cache`, `view:cache` as the deploy usually does (the routes changed: `/robots.txt`, `/sitemap.xml`, `/sitemaps/{name}.xml`), then `php artisan horizon:terminate`. Reload PHP-FPM.
5. `php artisan seo:fingerprint` (the backfill; about a minute), then `php artisan seo:sitemaps` (Meilisearch must be up).
6. The server cron must run `php artisan schedule:run` every minute. Without it `seo:fingerprint` and `seo:sitemaps` (04:30 and 09:45) and the hourly `catalogue:sync-redirects` never run, and the sitemaps go stale.
7. Optional, once the catalogue is imported (neither is scheduled, so run them by hand after a large import):
   - `php artisan catalogue:generate-meta-descriptions --dry-run`, then without `--dry-run`. It writes a short description (the product page's meta description) from the key points of products that have none, locks it so an import does not overwrite it, and never touches a hand-written one. `--brand="Name"` limits it to one brand. It lists the products that have no key points, for copy by hand.
   - `php artisan catalogue:generate-og-images` composes the 1200 x 630 link-preview image of each published product into `storage/app/public/og` (needs `php artisan storage:link --force`). It skips products that already have one; `--force` rewrites them, `--limit=N` stops after N, `--product=ID` does one. A product with no image keeps the default share image.
8. Check: `curl -sI https://frontlinesafetygear.com/robots.txt`, `/sitemap.xml` and `/sitemaps/products-1.xml` return 200 with `application/xml` or `text/plain` and **no** `X-Robots-Tag`; `curl -s .../products/<a slug> | grep -i robots` says `index, follow`.
9. Search Console: submit `https://frontlinesafetygear.com/sitemap.xml` (replacing the old one), then use "Validate fix" on the "Excluded by noindex tag" report and request indexing for the home page and a few categories.

## Titles and descriptions of category and brand pages

`App\Domain\Seo\ListingMeta` gives the unfiltered first page of a category or a single brand a keyword-led title and meta description (for example "Safety Boots UK: Steel Toe Cap Work Boots"). The wording for categories is `listing_meta` in `config/seo.php`, keyed by the collection's contract handle: `[title, first sentence]`, and the trade sentence ("Trade pricing, bulk orders and fast nationwide dispatch for UK businesses.") is added by the class. Put the main keyword first, and only say what the category holds. A category with no entry keeps its plain name and the generic description, and so does every filtered, searched or paged listing (`CategoryListing`, the `$thin` rule). A single brand page reads "{Brand} PPE & Workwear Supplier UK". Product pages are unchanged: their title is the product name and the vendor's short description, and the meta description is generated from the key points (`catalogue:generate-meta-descriptions`). The main product picture's alt text is the brand, name, safety class and the colour shown ("Safety Jogger LIGERO S1P in Black").

## Removed brands answer 410 Gone

`config/seo.php` `gone` lists the brands removed for good: `product_prefixes` (the brand's slug and a hyphen, because a product slug is `Str::slug(brand . ' ' . name)`) and `brand_slugs`. `ResolveProductSlug` and `ResolveBrandSlugs` answer 410 (the `errors/410` page, `noindex, follow` in production) for an address that matches and has no live product or brand behind it, so search engines drop it sooner than a 404. A product that still exists is never answered with 410, whatever the prefix. This is done in Laravel, not in the web server: production runs nginx, so a `.htaccess` file would do nothing. Add a brand here whenever `catalogue:remove-brands` removes one.

## Category intro text

The first, unfiltered page of a category shows an intro under its heading: the collection's Description, edited by staff in the admin (Catalogue, Collections). Later pages, filtered listings, brand pages and search do not show it, so the words are not repeated. It is shown as plain paragraphs, never as markup. `config/category_intros.php` holds a draft for each of the 27 categories (the client should review them). `php artisan catalogue:seed-category-intros` (or `php artisan db:seed --class=CategoryIntroSeeder --force`) copies a draft into every category whose Description is still empty, and turns the admin field into a rich text editor. It never overwrites text staff have written; `catalogue:seed-category-intros --force` replaces it on purpose, `--dry-run` shows what it would write. Run it once on the server after deploying, then `php artisan optimize:clear`.

The same intro is the page's meta description: on the unfiltered first page, `CategoryListing` takes whole sentences from the start of it, as many as fit in 160 characters (`MetaText::sentences`; a first sentence longer than that is cut at a word with an ellipsis). It replaces the `listing_meta` description there, which remains the fallback for a category with no intro and for every filtered, searched or paged listing. The title still comes from `listing_meta`. So editing the intro in the admin changes the snippet too; keep its first sentence or two the ones worth showing in search results.

## After removing brands or products in bulk

`catalogue:remove-brands` (CLAUDE.md, Brands) deletes products without going through the model events that keep the menu, fingerprints and sitemaps current, so after it:

1. `php artisan catalogue:refresh-menu`, then `php artisan optimize:clear`. This forgets the cached Products menu, its counts and the brand tiles (and nothing else, unlike `cache:clear`).
2. `php artisan catalogue:verify-index`, to confirm the search index matches the database.
3. `php artisan seo:fingerprint`, then `php artisan seo:sitemaps`, so the removed product and brand URLs leave the sitemaps.
4. Search Console: the old URLs now return 404, which is right. Resubmit `sitemap.xml`, and use Removals only if you want them dropped before Google recrawls.
