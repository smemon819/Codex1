# Phone Advisor plugin

Phone pages, a filtered list with search, a finder, a compare page and a used phone checklist in Urdu and English. Prices come only from shops that have the phone in stock.

## Install

1. Run `plugin/bin/build-zip.sh`. It makes `plugin/dist/phone-advisor.zip`.
2. In WordPress, open Plugins, Add New, Upload Plugin, and choose the zip. It needs PHP 8.3.
3. Set Settings, Permalinks to "Post name".
4. Load the 110 phones in the plugin with WP-CLI: `wp phone-advisor import wp-content/plugins/phone-advisor/phones.json --approve`
5. Open `/phones/`, `/find-a-phone/`, `/compare-phones/` and `/used-phone-checklist/`. These are the Urdu pages, the main language. The English pages start with `/en/`.
6. In the dashboard, open Phone Advisor: Waiting (approve or refuse), Prices (type a price you checked), History (undo) and Collector (nightly prices).

To put the list or finder inside an Elementor page, use a Shortcode widget with `[phone_list]` or `[phone_finder]`. They are in Urdu. Add `lang="en"` for English: `[phone_finder lang="en"]`.

`--approve` publishes everything in the file, so use it only for phones a person has checked.

## Nightly prices

The job reads price and stock from the shops you switch on. It uses no AI and costs nothing. It reads each page once a night, at most 60 pages of a shop, and the pages left over go first the next night. It waits 5 seconds between two pages of a shop, follows robots.txt, and stops when a shop refuses.

1. Set Settings, General, Timezone to Karachi, and check that the administration email is right.
2. Open Phone Advisor, Collector. Tick the shops and save. No shop is read before you do this.
3. Try it without saving anything: `wp phone-advisor collect prices --dry-run --pages=10`
4. Add this line to the server's cron. 21:00 to 23:50 UTC is 2:00 to 4:50 at night in Pakistan.

   `*/10 21-23 * * * wp phone-advisor collect prices --path=/path/to/site`

Without cron or WP-CLI, WordPress runs the job by itself for 20 seconds each hour when somebody visits the site. That is slower, but enough for 110 phones on a site with visitors.

What happens to a price:

| The shop says | Result |
|---|---|
| Same price | New date, no history line |
| Small change | Live at once |
| 10% or more, or far below the other shops | Waits for you. Prices of the other shops still go live |
| Sold out | Hidden at once |
| Page is missing, moved or has a new design | Nothing is guessed. The page is listed on the Collector screen |

You get one email when a shop cannot be read for 3 nights. If you refuse a price, the same price is not asked again.

## Good to know

- A price is hidden 14 days after it was checked. The nightly job renews it.
- Importing an old file does not bring back old prices: the offer with the newer date stays.
- Removing the plugin keeps its two tables, `pa_phones` and `pa_changes`.
- Yoast SEO: the plugin turns off Yoast's tags on phone pages. This is not tested with Yoast yet. Yoast also replaces the WordPress sitemap, so submit `/wp-sitemap-phones-1.xml` only when Yoast's sitemap is off.

## Test

Each test needs its own fresh site, because it changes the phones. Make one with `test-site.sh` in a new folder each time.

```bash
plugin/bin/test-site.sh /tmp/site wp-cli.phar
PHP_CLI_SERVER_WORKERS=4 php -S localhost:8099 -t /tmp/site/wp /tmp/site/wp/router.php &
wp() { php wp-cli.phar --path=/tmp/site/wp "$@"; }

# Saving, approving and undoing
wp eval-file plugin/tests/store.php engine/data/site.json

# Public pages and speed
wp phone-advisor import engine/data/site.json --approve
node plugin/tests/pages.js
node plugin/tests/speed.js

# Nightly prices, with made-up shop pages
wp eval-file plugin/tests/collector.php engine/data/site.json

# Approval screen
wp eval-file plugin/tests/admin-setup.php engine/data/site.json
node plugin/tests/admin.js
```

The PHP tests refuse a real site, and a test site that already has phones. They delete nothing.
