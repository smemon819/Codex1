# Phone Advisor plugin

Phone pages in English and Urdu, with prices from the shops that have the phone in stock.

## Install

1. Run `plugin/bin/build-zip.sh`. It makes `plugin/dist/phone-advisor.zip`.
2. In WordPress, open Plugins, Add New, Upload Plugin, and choose the zip. It needs PHP 8.3.
3. Set Settings, Permalinks to "Post name".
4. Load the 30 checked phones with WP-CLI: `wp phone-advisor import wp-content/plugins/phone-advisor/phones.json --approve`
5. Open `/phones/` and `/ur/phones/`.

`--approve` publishes everything in the file, so use it only for phones a person has checked.

## Good to know

- A price is hidden 14 days after it was checked. Until the collector is built, import a new file to refresh prices.
- Removing the plugin keeps its two tables, `pa_phones` and `pa_changes`.
- Yoast SEO: the plugin turns off Yoast's tags on phone pages. This is not tested with Yoast yet. Yoast also replaces the WordPress sitemap, so submit `/wp-sitemap-phones-1.xml` only when Yoast's sitemap is off.

## Test

```bash
plugin/bin/test-site.sh /tmp/site wp-cli.phar
php wp-cli.phar --path=/tmp/site/wp eval-file plugin/tests/store.php engine/data/site.json
php wp-cli.phar --path=/tmp/site/wp phone-advisor import engine/data/site.json --approve
PHP_CLI_SERVER_WORKERS=4 php -S localhost:8099 -t /tmp/site/wp /tmp/site/wp/router.php &
node plugin/tests/pages.js
```

`store.php` empties the plugin's tables. It refuses to run outside a test site.
