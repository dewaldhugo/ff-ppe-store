# Vendorsync Blackrock (BR) (ingestion phase)

**Status:** plan only. Nothing is built. The first round of questions is answered (see Decisions); two open questions remain at the end.

## Decisions (answered by the owner)

- Purchase multiples (12, 24, 30, 48): the price is per pair (per unit). Those SKUs are imported at the unit price. The storefront has no sell-in-multiples rule, so the multiple is not enforced; the stock figure is in units. The 3 SKUs with `#N/A` are treated as 1 and reported.
- Colour: the colour in the description where there is one, otherwise `Standard`.
- VAT: a flat 20%. Every Blackrock variant is `standard` (no `zero-protective`, not even on boots; customers pay 20% either way, `StoreTaxDriver`).
- Currency GBP, markup 1.5 (the default row), UK only.
- Files: the price list is imported once now; a CSV stock report arrives daily; how the files reach the server is decided after the first import.
- Rodo authorises the use of the website's images, datasheets and videos. The brand record and logo are to be added.
- Product videos are in scope, for the products whose page has one, and are **linked**, not copied (Design, item 7).
- Categories: a Blackrock section with no good home in the contract's tree gets a new leaf, created in the tree (`CategoryTree`, the foundation seeder, `catalogue:restructure-categories`, `docs/data-contract.md`, as the Beeswift leaves were); no product is forced into a leaf that does not describe it.
- `vendorsync:catalogue BR --limit=N` (a test run of the first N records, already a generic option of the command) is the way to test locally; the new commands take `--limit` too.

This is an ingestion phase, so CLAUDE.md's scope is inverted for it: the ingestion area is in scope and the storefront is not, apart from the touchpoints below. Add a line for this prompt to CLAUDE.md, Ingestion phases, when phase 1 starts.

Blackrock is Rodo Ltd's own workwear brand. Rodo supplies it to us as two files, and the public website blackrockworkwear.com adds the product detail the files lack. Only the Blackrock brand is in scope: the price list also carries ProDec, Fit For The Job, Baratec, Cutter and others, and they are ignored.

## What the files and the website give (measured, 15 December 2026)

| Source | What it holds | Gaps |
|---|---|---|
| Price list (`.xlsx`, sheet `Rodo Price List`, header on row 5, brand column) | 1,987 Blackrock SKUs: description, Item No., barcode, purchase multiple, price. A section row above each group names its category (30 sections). | No colour column, no stock, no RRP, no currency column, no product grouping. |
| Stock report (`.csv`: `Item No.`, `Description`, `Barcode`, `Item Category`, `Available Stock`, `Next Est Due Date`) | 2,198 rows with Blackrock in the description. | No price. Only 5 broad categories (130 rows just say `Blackrock`). |
| Website product page | Title, product code (style prefix), size range, safety rating, description, feature labels with icons, key bullets, images, a `DOWNLOAD SPECIFICATION` PDF, and on some pages a product video. | One page per style, not per SKU. Some pages have no product code. |

- The price list is the master. The stock report joins on Item No.: 1,964 SKUs are in both, and their barcodes agree except `CF3512` and `SF9609`.
- 23 SKUs are priced but not in the stock report (mostly trousers): they import with stock 0.
- 234 SKUs are in the stock report only. 38 are `XBRG…` plain-polybag repacks sharing a barcode with a priced `BRG…` glove. 196 have no price anywhere (the Hi-Vis T-shirt, polo and sweatshirt range, the Sustainable hikers and trainers, AquaCore wellingtons, extra boot and trouser sizes). No price means not imported (docs/vendorsync.md, Price), so they are reported as `not_priced`, not guessed.
- Purchase multiple is 1 for 1,803 SKUs, 12 for 164 (gloves and eyewear), 48 for 11, 30 for 4, 24 for 2, and `#N/A` for 3 (`8320009` to `8320011`).
- Colour is in the description for 988 SKUs (all clothing and hi-vis, `Hygiene Safety Footwear`, head protection) and absent for footwear in the other sections and for all gloves.
- Videos: a page with a video has a `<video id="product-video">` tag whose `<source>` is a self-hosted MP4 on `blackrockworkwear.com/storage/app/uploads/public/...` (not YouTube). Checked: the Tactical Ranger Hiker (5.9 MB, `video/mp4`, served with a 200) and the Carson have one; of the 10 random pages, 3 have one (Madison, Tactical Marshal, Tactical Officer) and 7 have none. So roughly a third of the pages, mostly footwear. The page's poster image is a site-wide placeholder, so it is ignored.
- Spot check of 10 random product pages: all had a Download Specification link. Declaration of conformity (7 of 10) and user information sheet (5 of 10) are not wanted. The Carson page's `CF10` plus a size gives its SKUs `CF1002` to `CF1015`, but `Sustainable Evo Safety Trainer` has no product code, and `CF10` is also a prefix of the Clayton SKUs (`CF102xx`), so a plain prefix match is not safe.

## Touchpoints outside the ingestion area

- `config/store.php` `markets.vendors`: UK only is already the default for an unlisted vendor, so no entry is needed; add `'BR' => ['uk']` anyway so it is stated. `docs/vendorsync.md`, `docs/data-contract.md` (Media: BR's sheet has no colour, and the `videos` collection now also holds vendor items, Design, item 7), `CLAUDE.md`.
- A migration adding the `BR` row to `vendor_markups` (like `2026_12_07_100000_vendorsync_add_stanley_vendor_markup.php`).
- The `Blackrock` Lunar brand and its storefront brand record and logo (approved): none exists in the repository. Add the record to `StorefrontBrandSeeder` and the logo to `public/images/brands`, taken from blackrockworkwear.com (never drawn or invented), then run `php artisan catalogue:trim-brand-logos` and commit the trimmed copy. If the site has no usable logo file, stop and ask for one.
- `docs/search.md` applies: the import writes products, so reindex them as the module already does.

## Design

Beeswift is the model (two files joined on a key, read from a local folder), with Stanley's handling of an xlsx with a named sheet. The mapper stays pure (no network): the website is read by a separate command into a local snapshot, and the catalogue run reads files only.

1. **Source** (`BlackrockSource`, `BlackrockColumns`, bound as `vendorsync.source.BR`, config `vendorsync.blackrock`, vendor entry `vendorsync.vendors.BR`): reads the newest `.xlsx` and the newest `.csv` in `VENDORSYNC_BR_INCOMING_PATH` (default `storage/app/vendorsync/blackrock/incoming`) with `Support\XlsxReader` (sheet by name). A missing file or column aborts the run (`SourceAborted`). The same file-age and future-date checks as Beeswift.
2. **Grouping.** A record is one product: the price list description with its size (and colour, when it states one) removed, for example `Carson Composite Trainer - Size 08 (Euro 42)`, `Hi-Vis Bodywarmer - Yellow - Size S`, `Oxygen-NF Glove - Size 08`, `Workman Trouser - Navy, regular leg - Size 30`. Strict patterns only: a description that does not parse is skipped and reported, never guessed. On the real price list this gives 226 products for 1,987 SKUs, none spanning two sections; the external ID is the slug of the product name and packaging.
3. **Website snapshot** (`php artisan vendorsync:blackrock-pages [--limit=N] [--refresh]`): reads the product URLs from the site's `sitemap.xml` (183 today), and fetches each page once, at most one request every 250 ms, an honest generic user agent, `robots.txt` respected (it allows `/product/*`), into `storage/app/vendorsync/blackrock/web/{slug}.json`: title, product code, size range, rating, description, bullets, feature labels and icon URLs, image URLs, and the specification PDF URL. A page that cannot be parsed is reported, never fatal.
4. **Matching a page to a product.** By name first (the page title against the price list stem), with the page's product code as a cross-check; a disagreement, a missing code (Sustainable Evo) or two candidates is reported and the product imports with no enrichment. A hand map `vendorsync.blackrock.page_overrides` handles the exceptions. Enrichment never blocks an import.
5. **Mapping.**
   - Category: `vendorsync.blackrock.categories` maps each of the 30 price list sections to a contract leaf. Where no existing leaf fits, a new leaf is created rather than reusing a near one (decided). The sections to look at first are Tactical Footwear, Hygiene Safety Footwear, Thermal Clothing, Knitwear, Disposable Coveralls, Other Protective Equipment and Other Blackrock Gloves. A mixed section such as Traditional Safety Footwear is split into leaves by the product's own wording and rating, like `FootsureMapper::footwearLeaf()`. An unmapped section drafts the product (`unmapped_category`). The full table, with the new leaves, is agreed with you before it is coded (phase 2).
   - Sizes: footwear on `shoe_size` (UK size from the description, EU size from the brackets), everything else on `garment_size` through `GarmentSizes`.
   - Colour: from the description when it states one (clothing, hi-vis, `Hygiene Safety Footwear`, head protection), otherwise `Standard`.
   - Tax: `standard` on every variant (a flat 20%, decided). No tax logic of its own.
   - Price: cost is the price list `Price` (GBP), price is cost x the BR markup (the default 1.5 row, `PricingRules::calculator('BR')`). No RRP in either file, so no compare price and no RRP check. The 40% price-change guard applies from the second price list on.
   - Purchase multiple: not used to skip anything. The price is per pair or unit, so a SKU with a multiple of 12, 24, 30, 48 or `#N/A` is imported at its price, and the multiple is kept in the vendor payload only. The storefront cannot enforce it, so a customer can order a single pair.
   - Stock: the stock report's `Available Stock` less the buffer (1); a SKU not in the report is 0. `Next Est Due Date` is not stored (the contract has no field for it).
   - Skipped and reported: `XBRG…` repacks and unpriced stock-only rows.
   - Enrichment from the page: `description`, `key_points` (the bullets, at most 10), `safety_class` and `standards` from the rating (`EN20345 S3 SRC` gives `S3`, `SRC`, `EN ISO 20345`), and `features` from the feature labels through a map to contract codes (Slip Resistant to `SR`, Fuel Oil Resistant to `FO`, Energy Absorbing Heel to `E`, Metal Free to `METAL_FREE`, Anti-static to `A`, Water Resistant to `WRU`; toe cap and midsole set `toecap` and `midsole`). A label with no code is kept as a key point and reported. Footwear only, as for the other vendors.
6. **Images.** The website is the only image source (Rodo has authorised it). The snapshot carries each page's image URLs, mapped to colours when the page makes that possible, otherwise to the product's colour. The existing image pipeline downloads them (throttled, WebP, 1200 px). Adding `BR` to `images.align.vendors` waits until we have seen the photos.
7. **Videos (nice to have, linked).** The snapshot records the `<source>` of the page's `product-video` tag, when there is one, and the mapper writes that `https` MP4 address to the vendor-owned `video_url` attribute (`NormalisedProduct::VENDOR_OWNED`, so a changed or removed link is picked up by the normal run and nothing is downloaded). The product page only accepts a YouTube embed address there today (`ProductPage::videoUrl()`), so this is a small storefront change: it also accepts a direct MP4 or WebM link (`VideoLink::parse()` already checks one) and shows it in a video player, as it does for a staff-added link. The data contract's `video_url` row says "YouTube embed URL"; it becomes "a YouTube embed URL or a direct https MP4 or WebM link". The video stays on Rodo's server, so it disappears from the page if they move it, and it is not on our hosting. Two other routes were rejected: a link in `product_video_links` (a storefront table with no way to tell a staff link from a vendor one) and copying the file into `videos` (not wanted).
8. **Stock.** The daily CSV is read by a stock feed for BR (`vendorsync.stock.BR`, `StockFeed`: Item No. to quantity) so `vendorsync:stock BR` updates quantities from the newest stock CSV in the incoming folder without reading the price list. The price list is read only by `vendorsync:catalogue BR`. The job is not scheduled until the delivery method is decided. A stock file older than the max age (`VENDORSYNC_BR_MAX_AGE_HOURS`, off by default, set it once the delivery sets file times) aborts, as for Beeswift.
9. **Datasheet (nice to have).** `vendorsync:product-sheets BR` mirrors the page's specification PDF into the `documents` collection (`type` = `product_sheet`, `language` = `en`, `colour` unset because one sheet covers every colour, `source_url`, `sha256`; the body must start with `%PDF`). The command and `ProductSheetSync` today read the Safety Jogger payload only, so both are extended to read the sheet URL from the BR snapshot. The declaration of conformity and the user information sheet are not mirrored (data contract). A product with no sheet is imported and published as normal.

## Phases (one branch and one commit each, tests with each, none run by me)

1. **Foundation.** Config, provider binding, `BR` markup migration, `BlackrockSource` and the grouping, a dry run that prints the products, the SKUs skipped and why, and the sections with no category yet. Tests on trimmed copies of both files in `tests/Fixtures/VendorSync/Blackrock`. **Built (not committed, nothing run through Pest):** see the Phase 1 result below.
2. **Mapper.** Categories, sizes, colour, tax, price, stock, `unmapped_category` drafting. Tests per rule.
3. **Website snapshot and enrichment.** `vendorsync:blackrock-pages`, matching, the label to feature map. Fixtures: saved copies of the Carson page and the spot-check pages (never the live site in tests).
4. **Images** from the snapshot.
5. **Datasheets and video links** for BR (the sheet mirror, and the `video_url` write plus the small storefront change).
6. **Stock feed** (`vendorsync:stock BR`, daily CSV).
7. **Docs and touchpoints.** `docs/vendorsync.md` (a Blackrock section), `docs/data-contract.md`, `CLAUDE.md`, `config/store.php` markets, the brand record, `docs/launch-checklist.md` (run order: `vendorsync:blackrock-pages`, `vendorsync:catalogue BR --dry-run`, `vendorsync:catalogue BR`, `vendorsync:images BR`, `vendorsync:product-sheets BR`, the video mirror, `catalogue:verify-index`; daily: `vendorsync:stock BR`).

## Not in scope

Reading the PDF contents, the declaration of conformity, the user information sheet, other languages, Blackrock's own feature icon images (the page's 8 pink hexagons; a follow-up if wanted), the 360 degree frames, size guides, scheduling (the delivery method of the files is decided after the first import), and any vendor API (there is none).

## Open questions

None are blocking. The daily stock CSV is the newest `.csv` in the incoming folder, whatever it is called, and how it arrives is decided after the first import.

## Phase 1 result (15 December 2026, real files)

`BlackrockSource` run on the two real files: 460 records. 226 products with 1,987 SKUs, 196 `not_priced` and 38 `repack_of_priced` stock rows (out of scope), 0 errors, 23 priced SKUs with no stock row, 57 SKUs with no size (one size items: respirators, ear defenders, traditional gloves). No product spans two price list sections and no two products share an external ID.

Things in Rodo's price list the mapper must handle, found by this run:
- **Two SKU pairs share a colour and size inside one product.** `5400808` and `5400809` are both `size 09` (the stock report says size 8 and size 9), and `BRG25111` and `BRG25211` are both `Size 11` (the second is probably the LC glove, mislabelled LS). The mapper imports the first and reports the second as `duplicate_variant`; nothing is guessed. Worth sending to Rodo.
- **Parts the parser does not understand** stay in the product name instead of being merged: `Machine Glove - Fingerless` and two spectacles ending `- Smoke`.
- **Children's sizes** appear once (`Child Hi-Vis Waistcoat`, ages 4-6, 7-9, 10-12). Kept as given; the contract's children's rule is Footsure's, so say if they are out of scope.
- **994 SKUs state no colour** (footwear and gloves), so they get `Standard`.

## Acceptance

- The VendorSync tests pass and `./vendor/bin/pint` is clean (you run them, I do not).
- `vendorsync:catalogue BR --dry-run` lists every Blackrock product, every skipped SKU with its reason and every section without a category, and writes nothing.
- After the full run, a Blackrock product page shows its description, features, safety rating, price ex VAT for a signed-in customer, images, and a product sheet link where the website had one.
