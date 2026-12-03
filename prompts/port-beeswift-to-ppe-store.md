# Prompt: port the Beeswift (BS) vendor from ff-ppe-store into ppe-store

Paste everything below the line into a Claude Code session opened in the ORIGINAL app's folder (the ppe-store repository, github.com/dewaldhugo/ppe-store, deployed at bridgegroup-ppe.com). Do not open it in ff-ppe-store.

---

You are working in the original ppe-store repository. Its copy, ff-ppe-store (Frontline Safety Gear), added a third vendor, Beeswift (vendor code `BS`). On this app's server `php artisan vendorsync:catalogue BS` answers `Unknown vendor 'BS'.`, because the code is not here. I want Beeswift added to this app. This is a port, not a copy: the two sites are different companies.

## Where the finished work is

In the ff-ppe-store repository on this machine, at `C:\Users\Dewald\Herd\ff-ppe-store`. It is a READ-ONLY reference.

- Read it with git: `git -C C:\Users\Dewald\Herd\ff-ppe-store show <hash> --stat`, `git -C C:\Users\Dewald\Herd\ff-ppe-store show <hash>`, `git -C C:\Users\Dewald\Herd\ff-ppe-store log --oneline`. You may also read its files.
- Never edit, commit in, branch in, pull into or push from ff-ppe-store. Never add it as a remote of this repository. Never touch its databases, Redis or search index (`ff_ppe_store`, `ff_ppe_store_testing`, `ff_ppe_store_` prefixes).
- This repository's own `origin` stays as it is. Never push anywhere else.

## The commits to read (oldest to newest)

| Commit | What it is |
|---|---|
| `f32d525` | Seven new categories for Beeswift's groupings: `CategoryTree`, `Complements`, `docs/data-contract.md`, `CatalogueFoundationSeederTest` |
| `495ddea` | The vendor itself: `app/Domain/VendorSync/Beeswift/*` (`BeeswiftColumns`, `BeeswiftFootwear`, `BeeswiftMapper`, `BeeswiftSource`, `BeeswiftText`), `Support/XlsxReader.php`, `Support/SkuIssues.php`, `VendorSyncServiceProvider`, `Console/ImagesCommand.php`, `config/vendorsync.php`, `docs/vendorsync.md`, `tests/Feature/VendorSync/BeeswiftMapperTest.php`, `BeeswiftSourceTest.php` |
| `674eadd` | `--limit` option for `vendorsync:catalogue` (a test run of the first N records). Needed to test BS safely |
| `efaaf69` | Beeswift products ship to the UK and the EU (`ShipsTo`, `config/store.php`, `docs/cart.md`). Only if this app has the `ships_to` market logic; otherwise ask me |
| `c1940d5` and the brand logo commits | Beeswift brand logos and the storefront brand entries. Only the brands this app already shows; ask me before adding logos or brand records |

`git -C ... log --oneline -i --grep=beeswift` finds anything else. Read the commit bodies: `495ddea` explains the design (two files joined on the SKU, one record per Web Group, the Excel reader with no package, categories, VAT, stock buffer, how the files arrive).

## Rules for this job (they apply on top of this repository's own CLAUDE.md, which wins on any conflict)

1. Rule 6 of the earlier port prompt (do not edit the ingestion area) does NOT apply to this job: `app/Domain/VendorSync`, `config/vendorsync.php`, the vendorsync migrations and their tests are in scope, but only for Beeswift. Do not change SJ or FS behaviour, and do not change an existing vendorsync migration (new tables or columns go in new migrations; Beeswift needs none as far as the commit shows, so confirm).
2. Work in phases. Your FIRST reply is a plan only (Phase 0). Do not change a file until I approve it.
3. A new branch for each change. Never commit to main. Commit only after I say the change is done, one commit per change, conventional message ending in the attribution line this session gives you. Merge into main and push only when I ask.
4. Write or update tests with every change. Do NOT run Pest or Pint after each change: I run the full pass before deploying. Say plainly in every wrap-up that nothing was run.
5. UK English and no em dashes in copy, comments or docs.
6. No new composer or npm packages. Beeswift reads Excel with its own `XlsxReader` (PHP zip and XML extensions). If you think a package is needed, say why and ask.
7. Never put secrets, keys, passwords or `.env` contents in chat, commits or files. I edit `.env` myself. New environment variables go in `.env.example` and the docs only.
8. The server is mine. Give me commands to run over SSH. Do not assume you can reach it.
9. DO NOT INVENT COMPANY DETAILS. Never copy a Frontline name, number, address, bank detail, logo or client wording into this app. Markups, VAT treatment and anything commercial: read this app's existing config or ask me.
10. Use Lunar's models, actions and pipelines. Verify package versions and APIs rather than relying on memory.
11. Shell commands run in Git Bash on Windows, but `php` is only on the PowerShell path: run `php`, `composer` and `artisan` from PowerShell. Bash heredocs collapse double backslashes, so write PHP namespaces with the file tools. Node scripts use `.cjs`.
12. Before running Pest, run `php artisan config:clear`, and use the testing database only.

## Phase 0: compare first, then plan (no code yet)

1. Read this repository's `CLAUDE.md`, `docs/vendorsync.md` and `docs/data-contract.md`.
2. Read the commits in the table with `git -C C:\Users\Dewald\Herd\ff-ppe-store show`. For each, say whether this app already has the code it builds on. The Beeswift code depends on things the two apps may not share. Check each of these in this app and report what is missing or different:
   - the vendor registration in `VendorSyncServiceProvider` (`vendorsync.source.{CODE}`, `vendorsync.mapper.{CODE}`) and `config/vendorsync.php` vendor entries;
   - the shared normalisers and `SkuIssues`;
   - `vendorsync:catalogue` and its `--limit` option;
   - the image pipeline: `images.align.vendors` (the cut-out and crop of main images), `ImageOptimiser`, `BackgroundRemover`, `SubjectAligner`. If this app has none of that, Beeswift can still import with plain images: tell me and list what to leave out;
   - the category tree: the seven new leaves (`high-visibility`, `waterproof-weather-protection`, `flame-retardant-arc-flash`, `first-aid-medical`, `knives-cutting-tools`, `safety-signs`, `hygiene-skin-care-spill-control`), the foundation seeder and `catalogue:restructure-categories`, and whether this app's `docs/data-contract.md` names its categories the same way;
   - the data contract itself (tax classes, product types, the way a vendor's VAT rate maps: Beeswift has 20% and 0% lines);
   - whether this app has `ships_to` markets and a vendor to market map.
3. Report anything in Beeswift that conflicts with this app's own code or contract, with a recommendation. Do not resolve it silently.
4. Give the plan: the changes in order, one branch and one commit each (suggested: categories and seeder, then the vendor and its tests, then `--limit` if missing, then markets, then docs), the files each touches, the tests each adds, and the questions you need answered (markup for BS, whether to include `ships_to`, brand logos).

Stop after the plan and wait for my approval.

## After the code is merged: what I will run on the server

Do not run these; give them to me when the code is ready, adjusted to this app:

```bash
php artisan migrate --force
php artisan db:seed --class=CatalogueFoundationSeeder --force
php artisan catalogue:restructure-categories --dry-run
php artisan catalogue:restructure-categories
php artisan cache:clear
php artisan horizon:terminate
```

Then put the two Beeswift files (stock list `.csv`, product data `.xlsx`) in the folder named by `VENDORSYNC_BS_INCOMING_PATH` and run:

```bash
php artisan vendorsync:catalogue BS --dry-run
php artisan vendorsync:catalogue BS --limit=50
php artisan vendorsync:catalogue BS
php artisan vendorsync:status
php artisan catalogue:verify-media
php artisan catalogue:verify-index
```

State clearly which environment variables the server needs for BS and which files must be in place first.
