# Phone Advisor WordPress Plugin Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Turn the engine and the 30 checked phones into a working WordPress site with English and Urdu pages, prices from several shops, filters, a finder and an approval list.

**Architecture:** One plugin, `plugin/phone-advisor/`, with the engine copied inside it when the zip is built. Live phones and the change history sit in two own tables. Every save goes through `Store::propose()`, which runs the engine's checker and publishes, holds or rejects. Pages are drawn on the server, so they work without JavaScript and load fast on slow phones.

**Tech Stack:** PHP 8.3, WordPress 7.2, Hello Elementor as the theme, no paid plugins, no build tools. PHPUnit 11.5 for the engine, WP-CLI and Playwright for the plugin.

**Spec:** `docs/superpowers/specs/2026-12-24-phone-advisor-design.md`

## Price sources

| Source | New or used | How the price gets in | Why |
|---|---|---|---|
| PriceOye | New | Collector reads it (plan 3) | `robots.txt` allows product pages |
| Mega.pk | New | Collector reads it (plan 3) | `robots.txt` allows product pages. Each size has its own page with price, stock and "PTA Approved" |
| Samsung Store | New, Samsung only | Collector reads it (plan 3) | `robots.txt` allows it |
| Techroid | New | Collector reads it (plan 3) | `robots.txt` allows everything. Pages say "PTA Approved" and "1 year". Its terms bar copying "content" without permission and do not name prices, so copy no text or photos |
| Shophive | New | Collector reads it (plan 3) | `robots.txt` has no rules. Its product pages do not say if a phone is PTA approved, so its price is shown with a note and never sets the finder's price |
| Advance Telecom | New, only itel and Tecno from our list | Collector reads it (plan 3) | `robots.txt` allows product pages. Its terms do not limit price use |
| Mistore | New, Xiaomi only | Hidden | The site asks every visitor to pass a robot check. We do not go around it |
| Telemart | New | Hidden | Same robot check. Trustpilot also has many refund complaints |
| Bawany Mobile | New | Hidden | Its site shows no prices. Orders go through phone or WhatsApp |
| Daraz | New | Hidden | Its terms, read on 2026-12-24, ban "any collection and use of any product listings, descriptions, or prices" without permission. This covers typing prices by hand too |
| OLX | Used | "See used prices on OLX" button. A range typed by a person only after the owner has read OLX's terms and they allow it | On 2026-12-24 OLX refused our automated visit (error 401), so we could not read its terms. It has taken legal action over automated access |
| Facebook Marketplace | Used | "Search on Facebook" button only | Meta limits automated collection, and we found no official listing API |

Robots rules are not the same as a site's terms. Read the terms of PriceOye, Mega.pk, Shophive and the Samsung Store before plan 3 runs on a schedule.

**Owner's rules, 2026-12-24:** show a shop only when it has the phone in stock, and hide every other shop. A shop whose stock we cannot check (Mistore, Telemart, Bawany Mobile, Daraz) is hidden too. Specs and owner reviews may come from any site that allows it.

## Global Constraints

- PHP 8.3, `declare(strict_types=1);` in every file.
- Escape on output with `esc_html`, `esc_attr` and `esc_url`. Use `$wpdb->prepare` for every value in SQL.
- Admin actions need `manage_options` and a nonce.
- English and Urdu are never on the same page. Urdu pages use `dir="rtl"`. Prices, sizes and model names sit in `<bdi dir="ltr">`.
- Every price shows its shop and date. Prices older than 14 days and used ranges older than 30 days are hidden.
- Offers without stock are never shown.
- Offers marked non-PTA are never shown. When a shop does not say, show a note and never use its price in the finder or as the lowest price.
- No phone photos, no people images, no gambling, dating, alcohol or interest-loan ads. Affiliate links say so beside the link and use `rel="sponsored nofollow"`.
- No visitor accounts, cookies or personal data.
- Pages must work at 360 px width with no sideways scroll.
- Finder, scores and labels never use AI.

## File Structure

| File | Job |
|---|---|
| `engine/src/Offers.php` | Prices of one size in many shops: checks, order, warnings |
| `engine/src/Used.php` | Checks a hand-typed used price range |
| `engine/src/Filter.php` | Phone list filters |
| `engine/src/Labels.php` | "Best for", "Strongest point" and "Not good for" labels |
| `engine/bin/export-site.php` | Joins facts, both texts and offers into `engine/data/site.json` |
| `plugin/phone-advisor/phone-advisor.php` | Plugin start file |
| `plugin/phone-advisor/src/Store.php` | Tables, propose, approve, refuse, undo |
| `plugin/phone-advisor/src/Router.php` | Addresses, language, canonical and hreflang |
| `plugin/phone-advisor/src/View.php` | Chooses the template and prepares its data |
| `plugin/phone-advisor/src/Words.php` | All fixed interface words in both languages, and the Roman Urdu search list |
| `plugin/phone-advisor/src/Admin.php` | Approval list, price entry, undo |
| `plugin/phone-advisor/src/Command.php` | `wp phone-advisor import <file>` |
| `plugin/phone-advisor/templates/*.php` | `phone`, `list`, `finder`, `compare`, `used` |
| `plugin/phone-advisor/assets/pa.css` | One small style file |
| `plugin/bin/test-site.sh` | Builds a throwaway WordPress with SQLite |
| `plugin/bin/build-zip.sh` | Copies the engine in and makes the zip |
| `plugin/tests/store.php`, `plugin/tests/pages.js` | Plugin tests |

---

> **Tasks 1 to 7 and 9 are built.** The code is in `engine/` and `plugin/`, so it is not repeated here. On 2026-12-24 the engine tests, `plugin/tests/store.php`, `pages.js` and `admin.js` all passed.

### Task 1: Engine: shop prices, used prices, filters and labels

**Files:** create `engine/src/{Offers,Used,Filter,Labels}.php` and `engine/tests/{Offers,Used,Filter,Labels}Test.php`; modify `engine/src/Phone.php`, `engine/src/Checker.php`.

**Interfaces:**
- Produces: `Offers::visible(array $offers, DateTimeImmutable $today): array`, `Offers::errors(array $offer): array`, `Offers::holds(array $old, array $new): array`, `Used::errors(array $used, int $newPrice): array`, `Used::isFresh(array $used, DateTimeImmutable $today): bool`, `Filter::apply(array $phones, array $wants, DateTimeImmutable $today): array{sizes, unknown}`, `Offers::best(array $offers, DateTimeImmutable $today): ?array`, `Labels::pick(Phone $phone, array $scores): array{best, strongest, weak}`, `Phone::fromModel(array $row, ?DateTimeImmutable $today = null): array`.
- An offer is `{shop, price, stock, pta, url, checked}`. With `$today`, the best shop's price becomes `shop_price`, so the scorer and finder need no change.
- New facts: `screen_type` (`amoled` or `lcd`), `zoom`, `memory_card`, `nfc` (true or false).

- [x] **Step 1: Write the failing tests**

- [x] **Step 2: Run them.** `cd engine && vendor/bin/phpunit tests`. Expected: errors such as `Class "PhoneAdvisor\Offers" not found`.
- [x] **Step 3: Add the four classes**

- [x] **Step 4: Change `Phone` and `Checker`**

`array_map(Phone::fromModel(...), $rows)` still works, because the second argument is optional.

- [x] **Step 5: Run all tests.** Expected: `OK (93 tests, ...)`.
- [x] **Step 6: Commit** `Add shop prices, used prices, filters and labels to the engine`

### Task 2: Data: second shop and the missing filter facts

**Files:** modify `pilot/phones.json`, `engine/bin/import-pilot.php`; create `engine/bin/export-site.php`, `engine/data/site.json`, `engine/tests/SiteDataTest.php`.

**Interfaces:**
- Produces `engine/data/site.json`: a list of engine rows, each with `text: {en: {...}, ur: {...}}` holding the keys in `Store::TEXTS`, and `offers` in every variant. Task 3 imports this file.

- [x] **Step 1: Write `SiteDataTest`.** It loads `site.json` and checks: 30 phones and 49 sizes; every offer gives `[]` from `Offers::errors()`; every text key is filled in both languages; `screen_type` is known for all 30; `Checker::check(null, $size)` never returns `reject`.
- [x] **Step 2: Run it.** Expected: fails, because `site.json` does not exist.
- [x] **Step 3: Collect the facts.** `screen_type` comes from the `quick.screen` text. Read `memory_card`, `nfc` and `zoom` from the saved spec pages. When WhatMobile says NFC is "market/region dependent", leave `nfc` out: it is not confirmed for Pakistan.
- [x] **Step 4: Collect prices from the other shops** into `pilot/offers.json`: Mega.pk, Techroid, Shophive and Advance Telecom, 96 offers for 28 phones. Match model, RAM and storage exactly. `import-pilot.php` already adds them to `engine/data/phones.json`. First Mega.pk check on 2026-12-24:

| Size | PriceOye | Mega.pk |
|---|---|---|
| Galaxy A07 4/64 | 37,495 | 39,499 |
| Galaxy A07 4/128 | 42,995, out of stock | 46,499 |
| Galaxy A07 6/128 | 53,495 | 54,999 |
| Galaxy A17 6/128 | 68,995 | 69,999 |
| Galaxy A17 8/256 | 76,995 | 81,999 |
| Galaxy A37 8/256 | 121,995 | 139,999 |
| Galaxy A57 8/256 | 155,995 | 159,999 |
| Galaxy A57 12/256 | 158,995 | 174,999 |
| Galaxy A57 12/512 | 199,995, out of stock | 211,999 |

- [x] **Step 5: Write `export-site.php`.** It joins the engine rows, which already hold the offers, with the texts from `pilot/phones.json`.
- [x] **Step 6: Run all tests, then commit** `Add Mega.pk prices and filter facts`

### Task 3: Plugin start file, tables, checked saves, undo and import

**Files:** create `plugin/phone-advisor/phone-advisor.php`, `src/Store.php`, `src/Command.php`, `plugin/bin/test-site.sh`, `plugin/tests/store.php`.

**Interfaces:**
- Consumes: `site.json`, `Checker::check()`, `Phone::fromModel()`.
- Produces: `Store::all(): array<string, array>`, `Store::propose(array $row, DateTimeImmutable $today): array{decision, reasons}`, `Store::changes(string $status, int $limit = 50): array`, `Store::approve(int $id): bool`, `Store::refuse(int $id): bool`, `Store::undo(int $id): bool`.
- Change status is one of `held`, `published`, `refused`, `replaced`, `undone`.

- [x] **Step 1: Write `plugin/bin/test-site.sh`.** It clones tag 7.2 of `github.com/WordPress/WordPress`, adds `github.com/WordPress/sqlite-database-integration` as a plugin, fills the two placeholders in its `db.copy` to make `wp-content/db.php`, installs with WP-CLI, links the plugin in and activates it. No MySQL is needed. Task 11 repeats the tests on MySQL.
- [x] **Step 2: Write the test**, run with `wp eval-file plugin/tests/store.php engine/data/phones.json pilot/phones.json`

- [x] **Step 3: Run it.** Expected: `Class "PhoneAdvisor\Wp\Store" not found`.
- [x] **Step 4: Add the start file and `Store`**

- [x] **Step 5: Add `Command`.** `wp phone-advisor import <file> [--approve]` proposes every row and prints one line per phone with the decision and reasons. `--approve` publishes the held rows of this file only, for the 30 phones the owner has already checked. A rejected row makes the command end with exit code 1.
- [x] **Step 6: Run the test.** Expected: 10 lines starting with `ok`, none with `FAIL`.
- [x] **Step 7: Commit** `Add the plugin with checked saves, approval and undo`

### Task 4: Addresses, languages and search engine tags

**Files:** create `plugin/phone-advisor/src/Router.php`, `plugin/tests/pages.js`.

**Interfaces:**
- Consumes: `Store::all()`.
- Produces: `Router::url(string $page, string $lang, string $id = ''): string`, and calls `View::render(string $page, string $lang, array $phones): string`.

- [x] **Step 1: Write `pages.js`** (Playwright). For the phone, list, finder, compare and used pages in both languages: status 200; right `lang` and `dir`; one canonical link; three hreflang links; the language link opens the same page in the other language; no sideways scroll at 360 px. An unknown phone gives 404. `/phones/?brand=samsung` has `noindex`; `/phones/?fbclid=1` does not.
- [x] **Step 2: Run it.** Expected: every page gives 404.
- [x] **Step 3: Add `Router`** and a `View` that returns only the page heading

- [x] **Step 4: Add page titles and descriptions** with `document_title_parts` and one `<meta name="description">`, in the page's language. If Yoast SEO is active, turn off its canonical, title and description on these pages with its own filters, so nothing appears twice.
- [x] **Step 5: Add all pages to the WordPress sitemap** with a `WP_Sitemaps_Provider` named `phones`, in both languages.
- [x] **Step 6: Run the tests, then commit** `Add English and Urdu addresses`

### Task 5: Phone page with price comparison, and a plain phone list

**Files:** `plugin/phone-advisor/templates/{phone,list}.php`, `src/{View,Words,Sitemap}.php`, `assets/pa.css`, `plugin/tests/pages.js`, `plugin/bin/build-zip.sh`.

- [x] Page tests, templates, shop comparison, schema.org data and screenshots at 360 px and 900 px. Only shops with stock are shown. The list shows only phones that a shop has. The filters and search come in task 6.

### Task 6: Phone list with filters and search

**Files:** create `templates/list.php`; extend `View.php`, `Words.php`, `pages.js`.

**Interfaces:** consumes `Filter::apply()`. Address words: `brand[]`, `min`, `max`, `ram`, `storage`, `stock`, `f[]`, `sort` (`price`, `new`, or a name in `Scorer::NAMES`), `q`.

- [x] **Step 1: Write the tests.**
  - Brand Samsung with maximum 100,000 shows only Samsung phones, each with a matching size and price.
  - 12GB RAM with maximum 100,000 shows none, and says which filter to loosen.
  - NFC shows a line such as "9 phones left out because we could not confirm this".
  - Bad input (`min=abc`, `sort=x`, `f[]=x`, `brand=a` where a list is expected) shows the page without that filter and never gives an error.
  - Filters stay in the address, so a filtered list can be shared on WhatsApp.
  - Search finds "redmi note 15", "sasta mobile" and "achi battery".
- [x] **Step 2: Run them and see them fail.**
- [x] **Step 3: Build a plain GET form** that works without JavaScript. On small screens the filters sit in a closed `<details>` with the number of active filters. Budget buttons: under 40,000; 40,000 to 60,000; 60,000 to 100,000; 100,000 to 150,000; above 150,000; or an own minimum and maximum.
- [x] **Step 4: Search.** Match the name first. Then turn words from a fixed list into filters or sorting. First list: `sasta` (sort by price), `battery`, `camera`, `gaming`, `5g`, and their Urdu spellings.
- [x] **Step 5: Run the tests and commit** `Add the phone list with filters`

### Task 7: Finder and compare pages

**Files:** create `templates/finder.php`, `templates/compare.php`; extend `pages.js`.

**Interfaces:** consumes `Finder::find()` with `budget`, `need`, `needs_5g`, `min_storage`, `brand`. Compare takes phone ids in `a`, `b` and optional `c`.

- [x] **Step 1: Write the tests.** Rs 80,000 for camera never starts with the itel City 300i. The A07 never leads a group. No phone appears twice. Each result shows its size, best shop, price and confidence label. Compare with two phones shows them side by side at 900 px and still fits at 360 px. An unknown or repeated id is ignored with a clear message.
- [x] **Step 2: Run them and see them fail.**
- [x] **Step 3: Build both pages.** The first phone in each group is open and the others sit in `<details>`. An empty group says why it is empty.
- [x] **Step 4: Add shortcodes** `[phone_finder lang="ur"]` and `[phone_list lang="ur"]`, so both can be placed in an Elementor page.
- [x] **Step 5: Run the tests and commit** `Add the finder and compare pages`

### Task 8: Used phones

**Files:** create `templates/used.php`; extend `templates/phone.php`, `Store.php`, `Words.php`, `pages.js`, `plugin/tests/store.php`.

**Interfaces:** a variant may hold `used: {low, high, ads, checked}`. `Store::propose()` rejects it when `Used::errors()` is not empty, and holds any change to it.

- [ ] **Step 1: Write the tests.** A fresh range shows "Used: Rs 50,000 to 58,000, from 7 ads, checked 24 December". A 31-day-old range is hidden. Four ads are rejected. The OLX and Facebook buttons open in a new tab with `rel="nofollow noopener"`.
- [ ] **Step 2: Run them and see them fail.**
- [ ] **Step 3: Add the used box** to the phone page: range (only when the owner has switched ranges on), two buttons, and a warning that the prices come from ads and may differ from the final price.
- [ ] **Step 4: Check the two search addresses by hand** in a normal browser before using them. [ASSUMPTION] OLX: `https://www.olx.com.pk/items/q-redmi-note-15`. Facebook: `https://www.facebook.com/marketplace/search/?query=redmi%20note%2015`. If one does not work, link to the site's front page.
- [ ] **Step 5: Write the checklist page** in both languages: check the IMEI with PTA (confirm the current steps on PTA's own site first), match the IMEI on the phone and box, check the original box and bill, test the screen, cameras, charging, SIM and speaker, check that the old owner's Google, Xiaomi or Samsung account is removed, meet in a safe public place, and never pay in advance.
- [ ] **Step 6: Run the tests and commit** `Add used prices and the used phone checklist`
- [ ] **Also:** add the "used" choice to the finder with the checklist link, and used price ranges to the Prices screen.

### Task 9: Admin: approval list, price entry and undo

**Files:** create `src/Admin.php`; extend `plugin/tests/store.php`, `pages.js`.

**Interfaces:** consumes `Store::changes()`, `approve()`, `refuse()`, `undo()`, `propose()`.

- [x] **Step 1: Write the tests.** A visitor and an Editor cannot open the page. A request without a nonce changes nothing. Approve, refuse and undo each work once. Typing a Mega.pk price adds the offer. A Mega.pk offer with a link to another site is refused with a clear message.
- [x] **Step 2: Run them and see them fail.**
- [x] **Step 3: Build three screens** under "Phone Advisor":
  1. **Waiting:** each held change with old and new values side by side, the reasons, source links, Approve and Refuse. When the live phone changed after the proposal, say so and ask for a new check.
  2. **Prices:** choose a phone and size, then correct or add an offer from an allowed shop (price, stock, PTA approved, link). Today's date is filled in.
  3. **History:** the last 50 published changes with Undo.
- [x] **Step 4: Show the number of waiting changes** beside the menu name.
- [x] **Step 5: Run the tests and commit** `Add the approval list and price entry`

### Task 10: Speed

**Files:** modify `View.php`, `Store.php`, `assets/pa.css`; extend `pages.js`.

- [ ] **Step 1: Write the test.** On a slow 4G setting (1.6 Mbit/s, 150 ms delay), the phone page's main content shows within 3 seconds, and the plugin adds under 60 KB, not counting the font.
- [ ] **Step 2: Measure before changing anything** and note the result.
- [ ] **Step 3: Urdu font.** Use the phone's own Urdu font first. Add Noto Nastaliq Urdu, hosted on our own site and loaded with `font-display: swap`, only if the test still passes.
- [ ] **Step 4: Cache scores and labels** in one transient, with the date in its name, and clear it on every publish and undo. Test that an approved price shows at once.
- [ ] **Step 5: Run the tests and commit** `Keep phone pages fast`

### Task 11: Zip file, MySQL check and handover

**Files:** create `plugin/bin/build-zip.sh`, `plugin/README.md`; modify the spec.

- [ ] **Step 1: Write `build-zip.sh`.** It copies `engine/src` into the plugin, leaves out tests, and makes `phone-advisor.zip`.
- [ ] **Step 2: Install the zip** in a fresh test site, import `site.json` with `--approve`, and run every test.
- [ ] **Step 3: Repeat on the owner's test site** with MySQL or MariaDB and Hello Elementor. This needs the hosting, and it is the first check on a real database.
- [ ] **Step 4: Write the README:** install, import, weekly approval in 5 steps, undo, and how to remove the plugin. Removing it keeps the tables unless the owner chooses to delete them.
- [ ] **Step 5: Tick this plan, update the spec, commit** `Package the plugin`

## What needs the owner

| Need | Before task | Note |
|---|---|---|
| Domain name | 11 | A temporary name works until then |
| Hosting or a test site with PHP 8.3 | 11 | Not a client's hosting |
| Daraz permission or affiliate feed | None | Optional. Ask Daraz for written permission to show its prices. Then add it to `Offers::SHOPS` |
| Read OLX's terms in a browser | 8 | Used ranges stay switched off until they allow it |

## Risks

| Risk | What we do |
|---|---|
| A shop changes its page or its rules | That shop's price disappears after 14 days. Other shops stay |
| Hand-typed prices take too much time | Used prices are optional. Start with the 10 most viewed phones |
| Two shops sell different warranties | Show the warranty only when the shop states it. Never say two offers are equal |
| Fake or too-cheap offers | An offer more than 25% below every other shop is held |
| Used ads are fake or old | Range from 5 or more ads, 30-day limit, warning text, checklist |

## Order

Tasks 1 to 7 and 9 are done and give a site you can open and check. Task 8 adds used phones. Tasks 10 and 11 make it ready for hosting.
