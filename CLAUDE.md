# CLAUDE.md

## Project

UK ecommerce store for Frontline Safety Gear (frontlinesafetygear.com), selling personal protective equipment (PPE) to UK customers in GBP. This repository started as a copy of the ppe-store project and is now independent of it: its own repository, databases, Redis and search prefixes, and server site. Products are dropshipped from two UK vendors (Safety Jogger, Footsure). Safety footwear is the launch category; workwear, gloves and head protection will follow.

Stack: PHP 8.4, Laravel 13, Lunar 1.5 (headless commerce, with its Filament 4 admin panel), MySQL 8, Redis, Laravel Horizon, Meilisearch via Laravel Scout, Livewire 3 and Tailwind CSS 4 (Vite 7) for the storefront, Spatie Media Library for images, Pest and Pint for tests and style. Hosted on a manually configured Debian 13 VPS (no Forge): this repository does not automate deployment.

## Local environment (Windows)

- Windows 11, Laravel Herd (free), PHP 8.4 set as Herd's global version, site served at https://ff-ppe-store.test (Herd names the site after the folder).
- MySQL 8.4 LTS runs natively (same major version as production): databases `ff_ppe_store` and `ff_ppe_store_testing`, user `ppe` (granted on both). Never point this project at the `ppe_store` databases or the unprefixed search index: they belong to the other site.
- Meilisearch 1.56.2 runs natively at http://localhost:7700 with a master key (same version as production).
- No Redis locally. Use `QUEUE_CONNECTION=database`, `CACHE_STORE=database` and `SESSION_DRIVER=database` in `.env`. Production uses Redis and Horizon, so code must work with both drivers: never call Redis directly.
- Horizon cannot run on Windows (no pcntl). Install it, configure it for production, and use `php artisan queue:work --queue=default,images,conversions` locally (`composer dev` does). Queue names are in `App\Support\Queues` (the one definition; configs and jobs use the constants); each has its own Horizon supervisor in production. A batch ignores its jobs' own `onQueue()`, so name the queue on the batch (`ImageRun` does); a test fails when a queueable class does not set its queue from `Queues`. `composer.json` fakes `ext-pcntl` and `ext-posix` under `config.platform` so Horizon installs on Windows: do not remove it.
- MySQL, Meilisearch, Redis and the server OS are operator-maintained: the repository cannot verify their versions.
- Shell commands run in Git Bash on Windows. Avoid Unix-only tooling in scripts and composer hooks.

## Scope boundary (read this first)

This repository contains two areas with different owners:

1. **Storefront and commerce** (your scope): catalogue, product pages, search and filtering, cart, checkout, customer accounts, admin customisation, emails.
2. **Vendor ingestion** (NOT your scope): `app/Domain/VendorSync/**`, `config/vendorsync.php`, `database/migrations/*_vendorsync_*`, and their tests (`tests/Feature/VendorSync`, `tests/Unit/VendorSync`, `tests/Fixtures/VendorSync`, `tests/Support/VendorSync.php`). The module is wired in by one line in `bootstrap/providers.php` (`VendorSyncServiceProvider`) and reads `database/fixtures/catalogue.json` through the fixture seeder. This module imports vendor data into Lunar and is developed separately.

Rules:
- Never create, edit or delete files inside the ingestion area.
- Never write code that calls vendor APIs or reads vendor feeds.
- Assume the Lunar database is populated correctly according to the data contract (docs/data-contract.md). If the storefront needs data the contract does not provide, stop and report it rather than inventing a workaround.
- The storefront reads catalogue data from Lunar models only. It must not read the `vendors`, `vendor_products` or `vendor_offers` tables. The one permitted read is the order line snapshot at checkout (see docs/data-contract.md, Orders and fulfilment). Admin reporting may read them where a task explicitly says so.
- The three Phase 1 `*_vendorsync_*` migrations (`vendors`, `vendor_products`, `vendor_offers`) were created so the storefront and fixtures can use the tables. They belong to the ingestion module: never modify them. Later `*_vendorsync_*` migrations also belong to the ingestion module.
- The fixture seeder (local and testing only) is the only storefront code that writes to the vendor tables. `DatabaseSeeder` may also call the ingestion importer locally when `VENDORSYNC_SEED_FROM_FIXTURES=true`.

## Ingestion phases

When the current phase prompt is an ingestion phase (prompts/phase-2-vendorsync.md or a later vendorsync prompt), the scope is inverted: the ingestion area (app/Domain/VendorSync, config/vendorsync.php, *_vendorsync_* migrations, tests/*/VendorSync, tests/Fixtures/VendorSync, tests/Support/VendorSync.php) is in scope and may be created and changed, and the storefront is out of scope except for the touchpoints the phase prompt lists (for Phase 2: `database/fixtures/catalogue.json`, `DatabaseSeeder`, the `bootstrap/providers.php` line). Existing vendorsync migrations remain unchanged; new tables and columns go in new migrations. The data contract still applies in full, and the importer must write exactly the shape the fixture seeder writes.

Ingestion rules for Safety Jogger and Footsure, the run safety limits, image handling, commands and the vendor table definitions are in [docs/vendorsync.md](docs/vendorsync.md). The Blackrock (BR) vendor (built, documented in docs/vendorsync.md) and its phases are in [prompts/vendorsync-blackrock.md](prompts/vendorsync-blackrock.md) (a new vendor, two Rodo files plus the brand's public website; the ingestion area is in scope for it, and so are the touchpoints that file lists). The current pricing-rules phase is [prompts/vendorsync-pricing-rules.md](prompts/vendorsync-pricing-rules.md); `docs/search.md` applies to it, because repricing is a bulk write that affects products.

Pricing rules (summary, details in docs/vendorsync.md): price = vendor cost x markup (set per vendor in the admin under Sales, Vendor markups, default 1.5, 1.0 to 5; `vendorsync:reprice` and the admin buttons reprice current listing prices from the stored cost, docs/vendorsync.md), never capped at the RRP; vendor prices that are not GBP are never converted or stored, and the Safety Jogger currency is unstable (EUR for different products on different runs), so a product is re-fetched up to 2 more times (after 2 s, then 10 s) and a non-GBP response never replaces a stored GBP price: the stored cost, price, compare price and availability are kept, the product is not drafted for it, the flip is reported (`held_currency`) and the product's hash is not advanced so the next run retries (a variant with no stored GBP price is left unpriced and its product drafted `non_gbp_price`; see "Currency instability" in docs/vendorsync.md); a product whose every variant has cost at or above its RRP is drafted `cost_at_or_above_rrp`; a vendor cost change above 40% is held for review (`--accept-price-changes=SKU,..`, `--accept-product=ID`, or bare with `--all`). Known gap: a product published by hand in the admin while a variant has no price breaks the storefront product page (Lunar `MissingCurrencyPriceException`); the importer keeps such products draft.

## Data contract

The data contract in [docs/data-contract.md](docs/data-contract.md) is binding. The ingestion module writes data in exactly that shape and the storefront depends on it. Changing it requires updating both sides, so treat it as fixed. Highlights that apply everywhere:

- Prices are integers in pence, stored ex VAT and shown ex VAT with an `ex VAT` suffix. There is no inc/ex VAT toggle (business buyers). A variant of a draft product may have no price row (non-GBP vendor price); a published product never does.
- Contract records without a native Lunar handle (tax classes, product types, tax zones, collections) are resolved by handle through `App\Domain\Catalogue\Keys\CatalogueKeys`. Never match on name.
- Product slugs come from `App\Domain\Catalogue\Urls\GenerateProductSlug` and never change once set.
- Listings and facets query Meilisearch only, through `App\Domain\Catalogue\Search\CatalogueSearch`.
- Built: the order line vendor snapshot, the checkout and card payments through Stripe (docs/cart.md). Not built: the per-vendor fulfilment view in the admin, order emails. There is no `buying_for_employees` question: every customer is treated as buying for employees (data contract, VAT).

## Docs

Read the matching file before you start the work it covers.

- Read [docs/data-contract.md](docs/data-contract.md) before touching seeders, search, catalogue, pricing, tax, media or order code.
- Read [docs/vendorsync.md](docs/vendorsync.md) before any ingestion phase work, or before reading or writing the vendor tables.
- Read [docs/search.md](docs/search.md) before changing the search indexer, index settings, listings or facets, or any bulk write that affects products.
- Read [docs/accounts.md](docs/accounts.md) before touching registration, login, password reset, email verification, My Account, the `login`/`register`/`account` routes, the customer and staff guards, or the mail those send.
- Read [docs/cart.md](docs/cart.md) before touching the cart, add to cart, the header cart badge, VAT on lines, delivery, the checkout, orders or `config/lunar/{cart*,orders,payments,taxes}.php`.
- Read [docs/seo.md](docs/seo.md) before touching robots directives, canonicals, `robots.txt`, the sitemaps, `lastmod` or the content fingerprints.
- Read [docs/launch-checklist.md](docs/launch-checklist.md) before any deploy or go-live task.

## Conventions

- PHP `^8.4` and constructor property promotion. Strict types and `final` classes are enforced by Pint (`pint.json`); `config/` and abstract classes are exempt.
- Domain code under `app/Domain/{Area}`, Livewire components under `app/Livewire/{Area}`. Small cross-cutting helpers live in `app/Support`; Blade components under `resources/views/components/{ui,home,storefront,layouts}`.
- Money is never a float. Use Lunar's `Price` and `Money` objects or integers in pence.
- Use Lunar's models, actions, pipelines and events. Do not duplicate cart, pricing, tax or order logic that Lunar already provides. If Lunar cannot do something, explain why before writing custom logic.
- Pest for tests, in `tests/Feature/{Accounts,Cart,Catalogue,Deployment,Pricing,Storefront,VendorSync}` and `tests/Unit`. Every feature ships with feature tests. Use the fixture seeder, never live vendor data.
- Run `./vendor/bin/pint` and `./vendor/bin/pest` before declaring a task done.
- No new composer or npm packages without stating why and asking first.
- UK English in all customer-facing copy (colour, catalogue, favourite). Never use em dashes in copy, comments or docs.

## URLs

Current routes (`routes/web.php`):

| Route name | URI | Target |
|---|---|---|
| `home` | `/` | view `home` |
| `shop` | `/shop` | view `pages.shop` (every top-level category) |
| (none) | `/products` | 301 to `/shop` |
| `category` | `/shop/{path}` | `CategoryListing`. `{path}` is the URL slugs of the collection's ancestors plus its own, e.g. `/shop/safety-footwear/safety-boots` |
| `search` | `/search` | `CategoryListing` |
| `brands` | `/brands` | `BrandIndexController`: brand tiles (logo or monogram) from `BrandDirectory`; customers select one or more |
| `brands.show` | `/brands/{brands}` | `CategoryListing` limited to the chosen brands. `{brands}` is one slug or several joined by commas; `ResolveBrandSlugs` 301s to the sorted, lower-case, de-duplicated form and 404s an unknown slug |
| `product` | `/products/{slug}` | `ProductPage` |
| `about` | `/about` | view `pages.about`: plain text, a heading and Markdown text edited in the admin (Website Content, About page; `AboutContent`, saved in `about_page_contents`, standard words until saved; raw HTML stripped, unsafe links refused) |
| `contact` | `/contact` | view `pages.contact`: enquiry form (Livewire `EnquiryForm`) emailing the same people as a new order (`STORE_ORDER_NOTIFICATION_EMAILS`), or the store email / `STORE_ENQUIRY_EMAIL` while none are set |
| `careers` | `/careers` | view `pages.careers`: Careers & Partnerships (footer, Company): the client's copy and two forms in grey boxes beside it, a spontaneous application (Livewire `Careers\ApplicationForm`: CV required, cover letter optional) and a channel partner application (`Careers\PartnerForm`: CV optional), each with a privacy tick, emailed with the files attached to the same people as a new order through `StaffMail`; nothing is stored. No commission rates and no territory promises on the page, on purpose |
| `wear-trials` | `/wear-trials` | view `pages.wear-trials`: the client's copy (free trials for approved business customers, three steps, Register for visitors who are not signed in) and a request form (Livewire `WearTrials\RequestForm`) emailing the same people as a new order through `App\Domain\Enquiries\StaffMail`, the same sender the Contact form uses |
| `login`, `register` | `/login`, `/register` | `LoginController`, `RegisterController` (`guest:web`, noindex; docs/accounts.md) |
| `password.request`, `password.email`, `password.reset`, `password.store` | `/forgot-password`, `/reset-password/{token}` | `PasswordResetLinkController`, `NewPasswordController` (`guest:web`) |
| `logout` | POST `/logout` | `LoginController@destroy` (regenerates the session, never invalidates it) |
| `verification.notice`, `verification.verify`, `verification.send` | `/email/verify`, `/email/verify/{id}/{hash}`, POST `/email/verification-notification` | `EmailVerificationController` (`auth:web`) |
| `account`, `account.profile.update`, `account.password.update` | `/account`, PUT `/account/profile`, PUT `/account/password` | `AccountController` (`auth:web`, `account.verified`, noindex) |
| `favourites`, `favourites.toggle` | `/favourites`, POST `/favourites/{product}` | `FavouriteController` (`auth:web`, noindex; docs/accounts.md, Favourites) |
| `favourites.quick-order` | `/favourites/quick-order` | `QuickOrder` (Livewire; `auth:web`, noindex; pick colour and size for each favourite and add it to the order; docs/accounts.md, Favourites) |
| `account.orders`, `account.orders.show`, `account.invoices`, `account.invoices.show` | `/account/orders`, `/account/orders/{reference}`, `/account/invoices`, `/account/invoices/{reference}` | `Account\OrderController`, `Account\InvoiceController` (`auth:web`, `account.verified`, noindex; docs/accounts.md, Member area) |
| `account.orders.reorder`, `account.addresses`, `account.addresses.*` | POST `/account/orders/{reference}/reorder`, `/account/addresses` (create, edit, default, delete) | `Account\OrderController@reorder`, `Account\AddressController` (`auth:web`, `account.verified`; docs/accounts.md, Member area) |
| `compare`, `compare.toggle`, `compare.clear` | `/compare`, POST `/compare/{productId}`, POST `/compare/clear` | `CompareController` (open to everyone, noindex): up to 4 products ticked on the cards or the product page, kept in the session (`App\Domain\Compare\Compare`); `/compare` shows them side by side (`CompareTable`), `?p=12,45,78` is a shareable link, and a bar along the bottom of every page counts the ticks |
| `cart` | `/cart` | `CartPage` (`auth:web`, noindex; docs/cart.md) |
| `checkout`, `checkout.complete` | `/checkout`, `/checkout/complete/{reference}` | `CheckoutPage` (`auth:web`, noindex, own clean layout), `OrderConfirmationController` (the customer's own placed order only; docs/cart.md) |
| `terms`, `privacy`, `cookies`, `accessibility`, `delivery`, `returns` | `/terms`, `/privacy`, `/cookies`, `/accessibility`, `/delivery`, `/returns` | views `pages.legal.*` in `x-storefront.legal-page` (text on the left, a `legal-nav` sidebar of the six pages on the right from the `lg` breakpoint, hidden on a phone): a first draft from how the store works, company details from `config/store.php`, delivery charge from `DeliveryPolicy`, return periods from `config/store.php` (`returns`), no noindex of their own (docs/launch-checklist.md: needs a solicitor's review) |

Rules:

- Always link with `route()`; never hard-code paths in views or tests. Product links use `route('product', $slug)`. **Category links go through `App\Domain\Catalogue\Urls\CategoryUrl`** (`for($collection, $params)` or `forHandle($handle, $params)`), which builds the path from the collection's ancestry. `CollectionPath` is the only code that works a path out, and `CollectionPath::PREFIX` (`shop`) is the only definition of the prefix.
- Only collections in the `categories` group have a `/shop` URL. `ranges` collections (Clearance, Industry ranges) 404 there. They will get their own prefix (for example `/ranges/{slug}`) in a later task.
- Collection URL slugs equal their contract handles at creation. After that the slug is editable in the admin, and the path follows the slug and the collection's position in the tree.
- `ResolveCategoryPath` (route middleware) resolves the path before the page mounts: an exact match renders; a retired path, a wrong ancestry or a case-only difference gets a 301 to the correct path; anything else is a 404. Two parents may each have a child with the same slug, so the full path is matched, never the last segment alone. Paths are compared in PHP, never through the database collation. `ResolveProductSlug` does the same case check for products.
- Trailing slashes 301 to the version without (`RedirectTrailingSlash`, storefront GET and HEAD routes only).
- Canonical links: a category or brand listing with any query string other than `page` points at the unfiltered URL, keeping `page` when it is above 1; `?page=N` points at itself and never at page 1. `/shop`, `/brands` and the static pages are not paginated, so any query gives the clean URL. A product, with or without `?colour=`, points at the clean product URL. `/search` keeps its own query in its canonical. All canonicals are absolute, on `APP_URL`, with no trailing slash (`App\Domain\Seo\CanonicalUrl`).
- When a category's slug or position changes, the old path is stored in `url_redirects` (`old_path`, `new_path`, `created_at`, unique on `old_path`) and 301s to the new one, for the category and every descendant. Chains collapse (A to B to C resolves A to C) and loops are refused. Detection runs from the Collection and Url model events (`CollectionRedirectObserver`), and `php artisan catalogue:sync-redirects [--dry-run]` is the backstop for raw tree rebuilds. It is scheduled hourly (`routes/console.php`, independent of `VENDORSYNC_SCHEDULE_ENABLED`) and runs after migrations at deploy (docs/launch-checklist.md). `collection_path_snapshots` holds each category's last known path.

## Storefront

- **Brands.** `storefront_brands` (slug, name, logo, tile colour) and `storefront_brand_members` (which Lunar brands it covers) are storefront-owned; the Lunar brands table is never changed. `StorefrontBrandSeeder` holds the brand list and logos (`public/images/brands`); run it after an import that adds brands. A Lunar brand with no storefront record still appears, with a slug from its name and a monogram. Product counts and brand pages query Meilisearch through `CatalogueSearch` (`ListingQuery::brandScope`). The product page shows the brand's logo 100px wide, from a trimmed copy in `public/images/brands/trimmed` (`php artisan catalogue:trim-brand-logos` writes them; run it and commit the result after adding a logo; the originals keep their margin for the tiles), linking to the brand's page.
- **Products menu.** The header's Products dropdown (`CategoryMenu::columns()`, `MenuPanel`, `config/menu.php`): each top-level category is a column with its count on the heading, then at most `menu.limit` (8) sub-categories, the ones with the most published products (in the admin order; with no counts, the first ones; a sub-category with no published product is left out), each with its count after the name, and a "View all" link when there are more. `menu.labels` gives a shorter menu name by handle where a name wraps (Tactical & Emergency). Under the columns a panel holds the home page's "Shop by standard" chips, the brands named in `menu.panel.brands` (Safety Jogger, Stanley, Portwest, Beeswift, Blackrock, each linking to its `/brands` page whether or not the database has products for it) as coloured tiles (`menu.panel.brand_tiles`: background colour (Portwest is on light grey) and a logo made for it in `public/images/brands/menu`; a brand without an entry shows its plain logo) followed by a "View all N brands" link to `/brands` (cached 10 minutes, left out when the index is down), and links (`menu.panel`). The drawer, footer and category grids are unchanged.
- **Design tokens.** Colours are tokens in the `@theme` block of `resources/css/app.css` (`brand-blue`, `brand-teal`, `brand-teal-light`, `brand-navy`, `ink`, `ink-muted`, `surface-muted`, `white`, `border`, `danger`, `success` and the disabled pair). Templates use only these tokens. `tests/Feature/Storefront/DesignTokensTest.php` reads the CSS and requires WCAG AA contrast (4.5:1) for every text and background pair used.
- **Buttons.** `x-ui.button` has two variants: primary (`brand-teal` fill, `brand-navy` text, navy with white text on hover; white on teal fails AA) and `accent` (the same fill, white on hover), which is only for navy surfaces. The add to cart and print invoice buttons use the primary style directly. The main menu bar is a light teal (`brand-teal-light`) with navy links, so it is quieter than the buttons, and the service strip above the footer is a teal band.
- **Robots, canonicals, robots.txt, sitemaps (docs/seo.md).** `App\Domain\Seo\SeoRobots` is the only place that decides a robots directive: outside production every page is `noindex, nofollow` (plus an `X-Robots-Tag` header, `AddRobotsHeader`), decided by `APP_ENV` alone (there is no flag; `STORE_NOINDEX` is gone); in production the route names in `config/seo.php` (`noindex_routes`: search, quote, compare, auth, account, cart, checkout, favourites) are `noindex, follow` and everything else is `index, follow`. A view never sets robots: the layouts print what `SeoViewComposer` gives them (the 404 page passes `:error="true"`). Canonicals go through `CanonicalUrl` (built from `config('app.url')`, never the request host). `/robots.txt` is a route (`RobotsTxtController`, closed outside production), so `public/robots.txt` must not exist; the sitemaps are static files in `storage/app/sitemaps` written by `seo:sitemaps` after `seo:fingerprint`, served by `SitemapController`.
- **Config-driven home page.** `config/homepage.php` holds the hero heading choices (`hero_headings`, one picked at random per page load), the heading and paragraphs under the hero (`intro`; staff replace them in the admin under Website Content, Home intro, saved in `home_intros`, `HomeIntroContent`, and a reset goes back to the config words), the "Shop by standard" chips (`standards`), the trust strip claims (`trust`; an empty slot is not rendered), the video section (`video_section` heading and intro, `videos` with an optional `caption` and `link` each, and `videos_held` for clips whose categories have not launched) and the Product Spotlight (`spotlights`: a campaign per product slug, shown as a feature block with the product's own long description and a button to the product; a campaign whose product is not published is left out, `HomeSpotlight`) and the testimonials (`testimonials`: a heading and items of `quote`, `role` and `sector`, nobody named, shown between the buying guides and the service strip, and left out when there are none), the "Shop by brand" logo strip (`brands`: a title and a `limit`; the brands of `/brands` from `BrandDirectory`, most products first except that Stanley is second and Portwest third, straight after Safety Jogger, each logo a link to that brand's products; it needs the search index for the counts, so it is left out, and the error reported, when the index cannot be reached) the PPE Health Check band above the brand strip (`health_check`: eyebrow, title, text, note and the three example scorecard rows; the button goes to the survey, `config('store.ppe_health_check_url')`; there is no Health Check page of its own) and the buying guides row (`guides`: a title, an intro and items of `route`, `title`, `text` and `link`, linking to pages by route name; an item whose route does not exist is left out). The page order is: hero, trust strip (a band of its own under the hero: full width on a 75% black background, bordered blocks, hidden on a phone), industries slider, shop by category, PPE Health Check band, shop by brand, best sellers (`HomeBestSellers`: most units on placed orders that did not fail or get cancelled, six in one row from lg; filled with other showable products while fewer have sold), featured products (twelve, six to a row from lg), Product Spotlight, video, buying guides, testimonials, service strip.
- **Related products.** `App\Domain\Catalogue\Related\RelatedProductIds` picks them once, on mount of the product page (`ProductPage::$relatedIds`, so choosing a colour does not search again): the vendors' `cross-sell` associations first (at most 6), then, while there are fewer than 6, in-stock products from the product's deepest category through `CatalogueSearch`, starting after the product's own id and wrapping round. A search outage is reported and leaves the vendor links alone. Prices follow `PriceDisplay` (guests see none).
- **Product page detail.** Under the buy form: the Safety standard block (`SafetyStandardPanel`: class, codes, standards, what each feature means, from the product's own attributes), the vendor's pictograms, not links (`ProductPictograms`: exactly the icons in the `pictograms` attribute, files in `public/images/pictograms`; nothing is derived from features, because the vendor picks the icons per product), the English product sheet for the chosen colour (media collection `documents`, `type` = `product_sheet`), and the industries as links to the `industry` facet of `/search`. Fastening is a specification row (the country of origin is not shown). The pictograms and the product sheet come from `vendorsync:catalogue SJ`, `vendorsync:pictograms SJ` and `vendorsync:product-sheets SJ` (docs/vendorsync.md), and are empty until those have run. `industries` is a filterable index field (`IndexSettings` version 4, docs/search.md).
- **Store identity.** `config/store.php` and `App\Support\Store` hold it. The address, phone number and email are fixed in `config/store.php` (no env variable). The other `STORE_*` values come from `.env` and each reads `TBC` until it is known (`STORE_REQUIRE_EMAIL_VERIFICATION` is a switch, not identity).
- **Customer accounts.** Full detail in [docs/accounts.md](docs/accounts.md). Hand-rolled on Laravel's own auth (no Fortify, Breeze or Jetstream). A customer is an `App\Models\User` on the `web` guard with a Lunar `Customer` attached through `customer_user`; staff are `Lunar\Admin\Models\Staff` on Lunar's separate `staff` guard and are never customers. Every storefront auth route names its guard (`auth:web`, `guest:web`). Customer logout regenerates the session and must never invalidate it, or a staff session in the same browser ends. `RegisterCustomer` and `UpdateCustomerProfile` write the User and Customer in one transaction and index the customer after the commit (`CustomerSearch`), so a search outage never undoes a sign-up. Account emails (`CustomerVerifyEmail`, `CustomerResetPassword`) go on the `default` queue. `STORE_REQUIRE_EMAIL_VERIFICATION` (default true) gates My Account on a verified address; `app:preflight` fails when it is on and `MAIL_MAILER` is `log` or `array`. Prices are shown to signed-in customers only (`App\Domain\Pricing\PriceVisibility`; guests see no price, no price filter or price sorts, no quantity field or add to cart button, and no `offers` in the JSON-LD; details in docs/accounts.md). New registrations must be activated by staff in the admin panel before they can sign in; then they see prices. New customers can pay by card only (Stripe, docs/cart.md); staff switch on 30 day account terms per customer (docs/accounts.md). **Client prices** (admin, Sales): an admin agrees a price for one customer on one product, ex VAT, replacing the listing price of every variant for that customer; `PriceDisplay` and the cart line step `ApplyCustomerPrice` apply it, the importer and Lunar's price rows are untouched (docs/cart.md, Client prices).

## Workflow

- Work in phases. Each phase prompt lists its deliverables and acceptance criteria. Do not start work outside the current phase.
- Before writing code for a phase, produce a short plan and list any assumption about the data contract.
- Verify package versions and APIs against current documentation (composer, Lunar docs) rather than relying on memory.
- Commit at the end of each completed step with a conventional commit message.

## Later

Known follow-ups, not in the current phase:

- None listed. (Footsure product lines split by size band are imported as one product, and `vendorsync:merge-splits FS` merges the ones already in the database: docs/vendorsync.md, Split product lines.)

## Launch checklist

Full list, with details, in [docs/launch-checklist.md](docs/launch-checklist.md). Nothing in it is done by default. Before go-live:

- [ ] Lift noindex: set `APP_ENV=production` and `APP_URL=https://frontlinesafetygear.com` in production (there is no noindex flag; `STORE_NOINDEX` is gone). Then the SEO deploy steps in docs/seo.md.
- [ ] Verify every homepage "Shop by standard" chip returns products on real data.
- [ ] Confirm the trust strip claims with the client.
- [ ] Confirm `pcntl` and `posix` exist in the server's PHP CLI before starting Horizon.
- [ ] Replace every TBC in the store identity (`STORE_*`).
- [ ] Before the first deploy of the customer accounts release, set `STORE_REQUIRE_EMAIL_VERIFICATION=false` in `shared/.env` (or configure a real `MAIL_MAILER` and `MAIL_FROM_ADDRESS`). Otherwise `app:preflight` fails by design. Password reset emails also need a real mailer (docs/accounts.md).
- [ ] Run `php artisan app:preflight` first on every deploy, and `php artisan catalogue:verify-media` and `php artisan catalogue:verify-index` after any import.
- [ ] Run `CatalogueFoundationSeeder` on the first deploy only, and use `storage:link --force`.
- [ ] Run `php artisan catalogue:sync-redirects` after migrations on every deploy (first run only takes snapshots), and make sure the server cron runs `schedule:run`.
