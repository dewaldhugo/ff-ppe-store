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
4. **Matching a page to a product.** By the page's product code first, with the name as a loose cross-check (changed in phase 3: the website names products differently from the price list, `Glide ESD Safety Trainer` against `Glide Trainer`, so the name cannot find a page). A SKU belongs to a code when it is the code, or the code and a size (one or two digits, or `S` to `6XL`). The page covering most of a product's SKUs wins; the page and the product must share a word that says what it is (not `boot`, `glove`, `safety`...). A page with no code is matched by its exact name only. Two pages that tie, names with nothing in common, or a page whose code fits none of the SKUs is reported and the product imports with no enrichment. A hand map `vendorsync.blackrock.page_overrides` handles the exceptions. Enrichment never blocks an import.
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
6. **Images.** The website is the only image source (Rodo has authorised it). The snapshot carries each page's image URLs, mapped to colours when the page makes that possible, otherwise to the product's colour. The existing image pipeline downloads them (throttled, WebP, 1200 px). `BR` is in `images.align.vendors` (added in phase 4, after the photos were seen: studio shots on white).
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

## Phase 2: categories and mapper (approved and built)

Built from the 226 products of the real price list. A product's leaf comes from its price list section, and where a section mixes kinds it is split by the product's own name (a strict word match, never a guess). Anything the rules do not place is drafted `unmapped_category`. The counts add up to all 226.

| Price list section (products) | Leaf | Products | Rule |
|---|---|---|---|
| Safety Trainers (21) | `safety-trainers` | 21 | the section (composite trainers stay here: the shape wins over the material) |
| Safety Shoes (4) | `safety-shoes` | 4 | the section |
| Traditional Safety Footwear (15) | `safety-boots`, `safety-shoes` | 14, 1 | `Shoe` in the name goes to shoes (Madison Ladies Shoe), the rest are boots, hikers, chukkas, dealer and rigger boots |
| Waterproof Safety Footwear (12) | `safety-boots`, `metal-free-metatarsal` | 7, 5 | `Metatarsal` or `Composite` in the name goes to metal-free and metatarsal |
| Composite (metal-free) Safety Footwear (11) | `metal-free-metatarsal` | 11 | the section |
| Wellingtons (3) | `safety-wellingtons` | 3 | the section |
| Tactical Footwear (9) | **new** `tactical-footwear` | 9 | police, emergency service and ranger boots, shoes and trainers (mostly EN ISO 20347 occupational, some S3) |
| Hygiene Safety Footwear (5) | **new** `hygiene-footwear` | 5 | food and hygiene clogs, slip-ons, lace-ups and a wellington |
| Latex, PU, Nitrile, Cut Resistant, Waterproof, Precision, Other, Traditional and Disposable gloves (60) | `gloves` | 60 | every glove section: the tree has one `gloves` leaf and the other vendors use it the same way |
| Waistcoats/Vests (6), Coats & Bodywarmers (12), Knitwear (10), Trousers (4) | `high-visibility` | 32 | every one is a hi-vis garment, and the contract puts a hi-vis jacket in High Visibility, not in Jackets |
| Trousers & Shorts (2) | `trousers-shorts` | 2 | the section |
| Disposable Coveralls (2) | `coveralls` | 2 | the section |
| Respiratory Protection (10) | `respiratory-protection` | 10 | the section |
| Eye Protection (10) | `eye-face-protection` | 10 | the section |
| Ear Protection (7) | `hearing-protection` | 7 | the section |
| Head Protection (4) | `hard-hats-helmets`, `hats-beanies-scarves` | 2, 2 | helmet and bump cap are hard hats and helmets; the woolly hat and the hi-vis beanie are hats |
| Thermal Clothing (9) | `base-layers` 2, `jackets-fleeces` 1, `hats-beanies-scarves` 2, `gloves` 2, `socks` 1, `insoles-laces-shoe-care` 1 | 9 | by name: vest and leggings, microfleece, woolly hat and neckwarmer, the two woolly gloves, socks, foil insoles |
| Other Protective Equipment (6) | `first-aid-medical` 2, `overshoes` 1, **new** `knee-protection` 3 | 6 | first aid kits, disposable overshoes, knee pads |
| Other Workwear (4) | `waterproof-weather-protection` 2, `socks` 1, `other-accessories` 1 | 4 | the Cotswold waterproof jacket and trouser, the boot socks, the work belt |

**Three new leaves**, created in the tree and not forced into a near one (decided):

| Handle | Name | Under | Product type | Why |
|---|---|---|---|---|
| `tactical-footwear` | Tactical & Emergency Services Footwear | Safety Footwear | `safety-footwear` (every footwear leaf) | a separate range on Blackrock's own site (tactical, police and paramedic boots); `occupational-footwear` is too wide and holds other vendors' products |
| `hygiene-footwear` | Hygiene Footwear | Safety Footwear | `safety-footwear` | food, healthcare and hygiene footwear is bought by a different customer than a work boot |
| `knee-protection` | Knee Pads & Kneeling Protection | PPE & Gear | `ppe` | three Blackrock products today, and no leaf for them (`other-ppe` is the catch-all, so they would get lost in it) |

Adding them touches `CategoryTree` (the tree, the order of the leaves in the menu, `LEAF_PRODUCT_TYPE` for the knee leaf), `docs/data-contract.md` ("39 leaves" becomes 42), `CatalogueFoundationSeederTest` (it asserts 39 leaves) and `catalogue:restructure-categories` (it creates a missing leaf in an existing database, as it did for the Beeswift leaves). No existing product moves.

**Not done, on purpose:** splitting `gloves` into types (cut resistant, disposable, grip). That turns a leaf into a parent and every Safety Jogger and Beeswift glove would have to move. Glove type is better as a filter later.

**Questions on this table**
1. Are the three new names and positions right?
2. Hi-vis rain jackets and trousers go to `high-visibility`, not `waterproof-weather-protection`. Agreed?
3. 19 product names are shared by 46 products, because the same product is sold packed several ways, each packing a separate SKU with its own code: Breeze, Drift and Flow Trainer (boxed or drawstring bag), Red Sole Safety Wellington (boxed or polybag), the four Latex Gripper Glove packings (carded, polybag, box of 30 pairs, 6 pair pack) and the other grip glove ranges the same way, Dextra Touch gloves (box of 100 or carded bag of 10), the FFP2 and FFP3 respirators (single or a pack of 5, 10 or 20), and the spectacles, goggles and ear defenders (carded or polybag). The plan shows the packing in the name when two products would otherwise share one (`Breeze Trainer (boxed)`, `Latex Gripper Glove (6 pair pack)`). Is that right, or should the packings be one product with a pack option (a larger change: a new product option)?
4. For a respirator pack (`20pk`) or a box of 100 gloves, is the price per pack or per item? You said gloves are priced per pair; the respirator packs have a purchase multiple of 1, so I assume the price is for the whole pack.

## Phase 3: website snapshot and enrichment (built)

- `php artisan vendorsync:blackrock-pages [--limit=N] [--refresh]` (`BlackrockPagesCommand`, `BlackrockPageFetcher`): reads `robots.txt` (stops when it forbids `/product/` or the sitemap), then the sitemap's `/product/...` addresses on the site's own host, and saves each page once as `storage/app/vendorsync/blackrock/web/{slug}.json` (`vendorsync.blackrock.web`: base URL, folder, user agent `CatalogueSync/1.0`, 250 ms between requests, 20 s timeout). A page that fails or has no title is listed and the rest go on. Only the sitemap or `robots.txt` stops a run.
- `BlackrockPage` reads a page: category, title, product code, size range, rating, description, key points, feature labels with icons, the full size images, the Download Specification PDF (not the declaration of conformity or the user information sheet) and the product video. Phases 4 and 5 use the images, the PDF and the video from the same files.
- `BlackrockPageMatcher` pairs a page with a product (design item 4 above). `BlackrockSource` reads the saved pages and puts the page, how it was found (`pageBy`) and why one was not trusted (`pageIssue`) in each record. `vendorsync.blackrock.page_overrides` (product ID to page slug, or `false`) is the hand map; it is empty.
- The mapper adds, for every matched product, the description and up to ten key points (the page's `Safety rating ...` bullet is left out, the product page has a block for it). On safety footwear it also adds the safety class, standard and features from the rating line (`BlackrockFootwear`: `EN20345:2022 S3L FO SR` gives `S3L`, `EN ISO 20345:2022`, `FO`, `SR`), the features from the labels through `vendorsync.blackrock.feature_labels`, and the toe cap when the page has a Toe Cap label and its words say the material. A bare `SR` is dropped when the rating says `SRA`, `SRB` or `SRC`. A label with no code becomes a key point and is reported (`unmapped_feature_label`). Not read, because the page does not state them in a readable form: the midsole, the cut, the upper (the specification PDF has them, and it is not read).
- Class values the website uses that the contract did not list (`S3L`, `S1PL`, `S7L`) are kept as stated and added to the data contract.

**Run on the real files with 62 saved pages** (the 59 pages fetched earlier for the spot checks, read from disk, not the live site): 55 of the 226 products found their page, all by product code, with no page the code fitted but the name refused. 55 have a description. On the safety footwear the pages gave classes `S3`, `S3L`, `S1P`, `S1PL`, `S7S`, `SBP`, `O3`; 25 products got a toe cap (19 composite, 6 steel). Labels with no code: `HSL Grip Rated`, `Touch Screen`, `Latex Coated`, `Sandy Latex Coated`, `FFP2`, `FFP3`, `Rail Industry Standard` and `Sleeveless`, all kept as key points. The other 171 products wait for the rest of the 183 pages: run `vendorsync:blackrock-pages` once to fetch them (about a minute at 250 ms a page). I did not do it; the 62 files in `storage/app/vendorsync/blackrock/web` came from pages already saved.

Tests: `tests/Feature/VendorSync/BlackrockPagesTest.php` (parser, rating reader, matcher, command with the site faked), more in `BlackrockMapperTest.php` and `BlackrockSourceTest.php`, and six trimmed real pages in `tests/Fixtures/VendorSync/Blackrock/pages` (written, not run by me).

## Phase 4: images from the snapshot (built)

I looked at six of the website's photos (the Carson trainer, a hi-vis vest, a cut resistant glove, the Tactical Ranger, an Austin colour and a Carson front view): the main picture of a page is a square 1320 px studio JPEG on a plain white background, the same kind as Beeswift's, so `BR` is added to `vendorsync.images.align.vendors` (the main pictures are cut out and cropped to their subject like the other vendors', and the cards add the margin). The other pictures of a page are used as they are.

- The mapper gives the image pipeline the page's pictures (`NormalisedProduct::images`): the full size upload (`storage/app/uploads/public/...`), with the page's resized 1320 px copy as the fallback address. The existing run downloads them (`vendorsync:catalogue BR` queues the image jobs, or `php artisan vendorsync:images BR`), throttled, WebP, at most 1200 px wide. Nothing about the pipeline changed.
- A product of one colour owns every picture. A product in several colours places a picture by its alt text when that is one of the product's colours (the page's main picture is named after its colour, for example `Black/Grey`), otherwise by the front of its file name: `CF33_02.jpg` is the code `CF33`, the front of that colour's SKUs (`CF3302`...). A picture that neither rule places, or whose code fits SKUs of two colours, is left out and reported (`unplaced_image`), never given to a colour on a guess. A `thumb_..._crop` picture (a 100 px copy of another) is dropped without a word. The first picture of each colour is its `main` picture and the rest are `detail`; the product's hero is the page's first picture. A colour with no picture of its own (the Pink executive waistcoat, four of the helmet's six colours) has none; the product page falls back as it does for the other vendors.
- A product with no matched page has no pictures and stays draft with `no_image` until its page is in the snapshot: the 171 products without a page today are exactly the ones the full snapshot run will pick up. A product whose page is not trusted (reported, see Phase 3) stays draft the same way until a `page_overrides` entry names its page.

**Run on the 55 matched products:** every one has pictures (62 main, 396 detail); the six multi-colour products place their pictures by colour (Austin 12, 11 and 11 for its three colours); no picture was left unplaced. Not run: the downloads themselves. I fetched six photos by hand to look at them and nothing else, so the first `vendorsync:images BR` is also the first time the pipeline sees the files (run it with `--limit` on `vendorsync:catalogue BR` first).

Tests: `BlackrockMapperTest.php` (the `pictures` group), written, not run by me.

## Phase 8: Rodo web shop as the second source (built)

Why: 171 of 226 products have no page on the brand website, so they had no pictures and stayed draft (`no_image`). Rodo's own shop lists 1,948 of the 1,987 SKUs (the 3 products it lacks all have brand pages) and has the same text and pictures. Decisions: the brand page wins where there is one; the shop only fills the gap; one JSON file per SKU saved by `vendorsync:blackrock-rodo` (the run never calls the shop); the shop's public GraphQL address is the only address read (robots.txt allows it, checked on every run); pictures from one SKU of each colour (up to 8, 1024 px); only the product data sheet PDF of the attachments; no feature labels in the shop, so they are read from the bullets for footwear (`rodo.feature_words`), which also gives the Features grid.

Result (real files, 16 December 2026): 1,552 SKUs asked for, 1,544 saved, 8 not on the shop (reported; none leaves a product without a SKU on the shop). All 171 gap products got a page; 170 have pictures (the one without is a brand page product whose page has none, `drift-trainer-boxed`), 133 have a data sheet, 50 footwear products have a class, features and a toe cap, 51 a Features grid. Tests: `tests/Feature/VendorSync/BlackrockRodoTest.php`, written, not run. Applying it: `vendorsync:blackrock-rodo`, then `vendorsync:catalogue BR --force`, then `vendorsync:images BR` and `vendorsync:product-sheets BR`.

## Follow-up: features as pictograms (built)

The page's feature labels were mapped to feature codes (the Key features tiles) but nothing showed the Safety Jogger style Features grid for Blackrock, and the structural labels (Toe Cap, Protective Midsole) were dropped altogether. Now `vendorsync.blackrock.pictogram_labels` maps 11 labels to icons in `public/images/pictograms` and the mapper writes them to `pictograms` (29 of the 55 matched products get a grid; the others have no icon labels). A label with an icon is not repeated as a key point; one with neither a code nor an icon is kept as a key point even when the bullets fill the ten (the bullets give way). Water Resistant has no icon on purpose (see docs/vendorsync.md). Tests: the `feature pictograms` group in `BlackrockMapperTest.php`, written, not run. Applying it needs `vendorsync:catalogue BR --force` (the payloads are unchanged, so the hash would skip them) after deploy.

## Phase 7: docs and touchpoints (built)

- `docs/vendorsync.md` has a Blackrock section (files, records, price and VAT, stock, categories, sizes, snapshot, images, sheet and video, brand); `docs/launch-checklist.md` has a "Release: Blackrock (BR) import" run order; `docs/cart.md` says Blackrock ships to the UK only; `CLAUDE.md` points at the Blackrock docs; `config/store.php` markets has `'BR' => ['uk']` (`ShipsToTest`); the data contract was updated in phases 2 and 5.
- **Brand record.** `StorefrontBrandSeeder` has `blackrock` ('Blackrock', covering the Lunar brand of the same name, the one the importer creates), with no logo, so its tile shows a monogram (test in `BrandsPageTest`).
- **The logo was not usable from the site (decided: monogram for now), then supplied by the client.** I looked at the two logo files on blackrockworkwear.com. The header logo (`storage/temp/public/3fe/274/148/6a9e97af60708446531055__4000.png`, 4000 x 2857) is a crimson hexagon and a **white** BLACKROCK wordmark on a transparent background: it is made for the site's dark header and is invisible on a white tile or on the product page. The footer file (236 x 188) is the hexagon with a white B inside. Neither can be used as it is, and recolouring the wordmark would alter the brand's logo, which was ruled out (taken from the site, never drawn or invented). Decision: the tile kept its monogram until the client supplied the full colour mark on its charcoal background; it is `public/images/brands/blackrock.png` (fitted to the 360 x 240 canvas, transparent border) with a trimmed copy for the product page (`catalogue:trim-brand-logos`), and the seeder row points at it. It shows as a dark box on the white tiles.

## Phase 6: stock feed (built)

`php artisan vendorsync:stock BR` updates quantities from the newest `.csv` in the incoming folder, without reading the price list (`BlackrockStockFeed`, bound as `vendorsync.stock.BR`, run by the existing `StockSync`).

- **What it does.** `Available Stock` by item number goes to `vendor_offers.stock`, and the variant gets it less the buffer (1), 0 for a SKU taken off sale; only variants whose in-stock state changed are reindexed. Rows for SKUs that are not imported (the stock-only and `XBRG` repack rows, other Rodo brands) are ignored. An imported SKU the report no longer lists is given 0, as the catalogue run does for a SKU the report does not have. A report with no Blackrock row at all is refused (nothing changes), so a wrong or empty file never takes the range off sale. A report older than `VENDORSYNC_BR_MAX_AGE_HOURS` (off by default), dated in the future, or without the expected columns aborts the run, as for the catalogue run.
- **One reader.** The stock report logic moved out of `BlackrockSource` into `BlackrockStockReport` (which file, freshness, the Blackrock rows, the quantity rule), so the catalogue source and the feed read it the same way. The source's behaviour and error messages are unchanged.
- **Stock authority.** `vendorsync.vendors.BR.stock_authority` is now `feed`: after a variant exists the daily report owns its quantity (a catalogue run keeps it), and the catalogue run still gives a new variant its first figure from the same report.
- **Not scheduled.** How the CSV reaches the server is decided after the first import (see Open questions); the command is run by hand until then. The daily job and its delivery are phase 7 / operator work.

**On the real report:** 2,199 Blackrock SKUs, every priced SKU's figure agrees with the figure the catalogue run uses (1,964 match, the 23 priced SKUs without a row are the ones the feed zeroes once imported). Not run: the command itself (no Blackrock products are imported locally).

Tests, written and not run: `BlackrockStockTest.php`.

## Phase 5: specification PDF and video link (built)

- **Datasheet.** `vendorsync:product-sheets BR [--product=ID] [--refresh]` stores each product's Download Specification PDF (the page's `spec_url`, a file on the brand's own host) in the product's `documents` collection as `type` = `product_sheet`, `language` = `en`, no colour (it covers every colour), `source_url`, `sha256`, exactly as Safety Jogger's sheets are, and the product page's existing "Download Product Sheet" button links it. The PDF is only downloaded and stored: its text is never read for enrichment. `ProductSheetSync` picks the list by vendor (`blackrockPlan()` for `BR`: one `.pdf` URL from the stored payload's page, none when there is no page); the download, the `%PDF` check, keep-when-unchanged, `--refresh`, removal of a sheet the page stopped offering and the protection of hand-added sheets are the shared code. Not queued and not scheduled, like Safety Jogger's.
- **Video.** The mapper writes the page's video to the vendor-owned `video_url` when it is a direct https link to an MP4 or WebM file (no query); nothing is downloaded or mirrored. The product page (`ProductPage::vendorVideoFile`) shows such a link in a video player (poster frame one second in) in the vendor's slot, before any uploaded or linked videos, while the YouTube embed frame is unchanged. Data contract `video_url` row updated.
- **Run on the 55 matched products:** 55 specification PDFs offered, 19 product videos linked, none dropped. Not run: the PDF downloads (the sheets command needs the products imported first).

Tests, written and not run: `BlackrockSheetsTest.php` (sheets, command, video link on import), the `video link` group in `BlackrockMapperTest.php`, and a product page test for the player in `ProductPageTest.php`. The Blackrock file helpers moved from `BlackrockSourceTest.php` to `tests/Support/blackrock-files.php` so the new test file can share them.

## Phase 2 result (15 December 2026, real files)

`BlackrockMapper` (`app/Domain/VendorSync/Blackrock`, bound as `vendorsync.mapper.BR`, categories in `vendorsync.blackrock.categories`) run on the two real files: 226 products, 1,985 variants (the 1,987 SKUs less the two duplicate colour and size pairs, reported and skipped), 0 errors, 0 draft reasons (no unmapped section, no unreadable size, no missing price), no two products with the same name. The category counts are the table above (62 gloves are the 60 in the glove sections and the two woolly gloves from Thermal Clothing).

Decisions that went into it:
- The three new leaves (`tactical-footwear`, `hygiene-footwear`, `knee-protection`) are in `CategoryTree`, `docs/data-contract.md` (42 leaves), the foundation seeder test and the cart complement rules (`knee-protection` goes with trousers, gloves and boots; footwear leaves need none). An existing database gets them from `CatalogueFoundationSeeder` and their menu position from `catalogue:restructure-categories`, as for the Beeswift leaves.
- Open questions 3 and 4 above were left at the stated defaults: the packing is shown in the name only when the source finds two products with one name (`Breeze Trainer (boxed)`, payload key `sharedName`), and a pack or box is priced per pack as the price list gives it. The purchase multiple is not used.
- Every variant is `standard` rated (flat 20%); there is no RRP, so no compare price and no `cost_at_or_above_rrp`.
- Trousers join the leg to the waist (`32 Regular`), sorted by waist then leg. Glove sizes lose their leading zero (`08` is `8`), the same as the other vendors' gloves. A row with no size is One Size.
- Colour is written with capitals (`black/grey` is `Black/Grey`); no colour is `Standard`.
- No description, safety class, feature, image or video yet: those are phases 3 to 5. An imported product is drafted `no_image` by the writer until phase 4.

Tests are in `tests/Feature/VendorSync/BlackrockMapperTest.php` (written, not run by me).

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
