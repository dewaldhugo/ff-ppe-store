# Prompt: port the latest ff-ppe-store changes into ppe-store

Paste everything below the line into a Claude Code session opened in the ppe-store folder (`C:\Users\Dewald\Herd\ppe-store`, github.com/dewaldhugo/ppe-store). Do not open it in ff-ppe-store. Run it each time you want to catch up; it works out for itself what is new.

---

You are working in the ppe-store repository. ff-ppe-store (Frontline Safety Gear) started as a copy of it and has been developed further. I want its useful, general changes ported back, as a repeatable catch-up. This is a port, not a copy: the two sites are different companies.

## Where the changes are

ff-ppe-store is at `C:\Users\Dewald\Herd\ff-ppe-store`. It is a READ-ONLY reference.

- Read it with git: `git -C C:\Users\Dewald\Herd\ff-ppe-store log ...`, `show <hash>`, `show <hash> -- <path>`, `diff <a> <b> -- <path>`. You may read its files.
- Never edit, commit in, branch in, pull into or push from ff-ppe-store, never add it as a remote of this repository, and never touch its databases, Redis or search index (`ff_ppe_store`, `ff_ppe_store_testing`, `ff_ppe_store_` prefixes). This repository's `origin` stays as it is; never push anywhere else.

## The ledger: docs/ff-sync.md (this repository)

`docs/ff-sync.md` records where the last catch-up stopped, so every run starts from the same place. It holds:

1. `Last ported ff commit: <hash> (<date>)`, the newest ff commit that has been dealt with (ported or deliberately skipped).
2. A table of ff commits that were skipped on purpose, with the reason (Frontline-only, ingestion area, not wanted here, already here). A skipped commit is never asked about again.
3. A table of standing decisions for this company (for example its delivery charge, its return periods, which categories the featured row uses), so a decision is made once.

If the file does not exist yet, create it in the first change with `Last ported ff commit: cbbd950 (2026-12-06 16:44)`. That is the last ff commit covered by the sync commits `feat/ff-sync-dec5` and `feat/ff-sync-dec6`. Update it in the same commit as the port, never separately.

Rule 6 below changed the ingestion-area policy on 2026-12-08 (it used to be skipped entirely): on your first run after this change, also re-check the ledger's skipped-commits table for rows reasoned "ingestion area" or "Frontline-only ... vendor" from before that date, and bring those forward for classification too, not just commits newer than `Last ported ff commit`.

## Rules (they apply on top of this repository's own CLAUDE.md, which wins on any conflict)

1. Work in phases. Your FIRST reply is the Phase 0 plan only. Change no file until I approve it.
2. One new branch per catch-up, named `feat/ff-sync-<mmdd>`. Never commit to main. Commit only after I say the work is done, with a conventional message ending in the attribution line this session gives you (one commit per ff change, or one commit for the whole sync if I say so). Merge into main and push (origin only) only when I ask.
3. Write or update tests with every change. Do NOT run Pest or Pint: I run the full pass before deploying. Say plainly in every wrap-up that nothing was run.
4. UK English and no em dashes in copy, comments or docs.
5. No new composer or npm packages without saying why and asking first.
6. The vendor ingestion area (`app/Domain/VendorSync`, `config/vendorsync.php`, `*_vendorsync_*` migrations and their tests) IS in scope: bring it over in full, as it stands today in ff-ppe-store, covering every vendor (SJ, FS, BS, ST), not only commits since the last sync. ppe-store likely has its own vendorsync module that evolved independently since the fork (ff-ppe-store started as a copy of it): before overwriting anything, diff the two (`git -C C:\Users\Dewald\Herd\ff-ppe-store diff <fork-point> main -- app/Domain/VendorSync config/vendorsync.php` against this repository's own history of the same paths) and tell me about any ppe-store-only change to vendor ingestion code that a wholesale replace would lose, before replacing it.
7. No secrets, keys or `.env` contents in chat, commits or files. I edit `.env` myself. Tests use made-up `example.test` addresses.
8. The server is mine. Give me commands to run over SSH; do not assume you can reach it.
9. DO NOT INVENT OR COPY COMPANY DETAILS. Never bring a Frontline name, company or VAT number, address, phone number, email, bank details, logo, brand wording or client copy into this app. Where a change needs this company's own value, read it from this app's config, take it from the standing decisions in the ledger, or ask me; otherwise leave it `TBC` and list it for me.
10. Use Lunar's models, actions and pipelines. Verify package versions and APIs rather than relying on memory.
11. Environment: shell commands run in Git Bash, but `php`, `composer` and `artisan` are only on the PowerShell path, so run them from PowerShell. Bash heredocs collapse double backslashes, so write PHP namespaces with the file tools, not shell scripts. Node scripts use the `.cjs` extension. New Tailwind classes and images need `npm run build`: tell me, do not run it unless I ask. After adding a Blade class component run `php artisan view:clear`.

## Phase 0: find what is new, classify it, plan (no code yet)

1. Read this repository's CLAUDE.md, the docs it names for the areas you will touch, and `docs/ff-sync.md`.
2. List the new ff commits, oldest first, merges left out:
   `git -C C:\Users\Dewald\Herd\ff-ppe-store log --reverse --no-merges --format="%h %ad %s" --date=short <last ported hash>..main`
   Later commits often undo or rework earlier ones (a page added then removed, a size changed three times). Group them by feature and port the FINAL state, not each step. Check the net diff of the files involved (`git -C ... diff <last ported hash> main -- <path>`).
3. Classify every group, using the rules below, into: PORT, PORT WITH THIS COMPANY'S OWN CONTENT, ALREADY HERE (this app has it or something equivalent), or SKIP (with the reason for the ledger). For each PORT, check the prerequisites exist here (member area, favourites, staff approval, account terms, Stripe checkout, Lunar admin extensions, the home page sections it changes). If one is missing, STOP on that item and tell me rather than inventing a workaround. Also check the admin panel path: ff uses `/admin`, this app may still use `/lunar` (the Lunar panel id stays `lunar`).
4. Reply with one table: feature, ff commits, classification, prerequisites present, conflicts with this app's own differences, decisions I must make, proposed order. Ask all the decisions in one go, then wait for my go-ahead.

## Classification rules

PORT (behaviour that is the same for any company): layout and behaviour of storefront pages and components, admin extensions, cart, checkout, account, order, email and invoice logic, search and listing behaviour, accessibility and styling fixes, tests.

PORT WITH THIS COMPANY'S OWN CONTENT (mechanism yes, words and pictures no): home page sections driven by `config/homepage.php` (hero headings, the standards chips, trust strip claims, video lists and captions, Product Spotlight campaigns, testimonials, buying guides, brand strip), the featured product categories, legal and policy page text, delivery amounts, return periods, About and Contact copy, store identity in `config/store.php`, the footer wording. Port the code, leave this app's existing content alone unless I give new content, and list what I must supply.

SKIP, Frontline only: the phone number, address and email; Frontline logos and icons (`public/images/frontline-*`), hero and industry photos, brand logos and pictograms that ff added for its own range, campaign posters, video files (ff's are hosted by frontline-footwear.com, never point this app at them), `public/email` images, the scorecard address (`store.ppe_health_check_url`), the Stanley brand ordering, ff's `database/fixtures` changes (company-specific sample data; the vendor ingestion code itself is ported per rule 6, but not ff's fixture catalogue), ff's categories.

SKIP or ASK, structure that may differ: removed pages (for example the PPE Health Check page was removed in ff on 2026-12-08: ask whether this app keeps its own), changed routes, and any feature this app already has in a different form. Never replace an existing different implementation without telling me first.

## Phase 1 onwards: port, one feature at a time

For each approved feature, in order:

1. Read the ff commits and their tests (`git -C ... show <hash>`), then write the behaviour here, adapted to this app's own structure and names. Do not paste whole files that carry Frontline content.
2. Write or update the tests in this app's own style, with this app's own values.
3. Add a launch-checklist line if a go-live action is needed (a rebuild, a seeder, a config value, a legal review).
4. After the last feature, update `docs/ff-sync.md` (new last ported hash, new skipped rows, new standing decisions) and the matching lines in this repository's CLAUDE.md if a route, convention or home page order changed.
5. Wrap up with: what was ported, what was skipped and why, what I must supply (every `TBC`), commands I must run (`npm run build`, `php artisan view:clear`, seeders, migrations), and an explicit statement that no tests or Pint were run.
