#!/usr/bin/env bash
# Makes a throwaway WordPress with SQLite, the Hello Elementor theme and the built plugin: test-site.sh <empty folder> <wp-cli.phar>
# Then: php -S localhost:8099 -t <folder>/wp <folder>/wp/router.php
set -euo pipefail
[ $# -eq 2 ] || { echo "Use: test-site.sh <empty folder> <wp-cli.phar>" >&2; exit 1; }
here="$(cd "$(dirname "$0")" && pwd)"
mkdir -p "$1"
[ -z "$(ls -A "$1")" ] || { echo "$1 is not empty" >&2; exit 1; }
site="$(cd "$1" && pwd)"
phar="$(realpath "$2")"
wp() { php "$phar" --allow-root --path="$site/wp" "$@"; }

clone() { git clone -q --depth 1 "$@"; }
clone --branch 7.2 https://github.com/WordPress/WordPress "$site/wp" &
clone https://github.com/WordPress/sqlite-database-integration "$site/sqlite" &
clone https://github.com/elementor/hello-theme "$site/hello" &
wait
content="$site/wp/wp-content"
mkdir -p "$content/plugins"
mv "$site/hello" "$content/themes/hello-elementor"
# The theme's repository holds only the source of its styles. Without this step the pages would be tested without them.
theme="$content/themes/hello-elementor"
npx --yes sass@1.89.0 --no-source-map --style=compressed --quiet "$theme/dev/scss/reset.scss:$theme/assets/css/reset.css" "$theme/dev/scss/theme.scss:$theme/assets/css/theme.css" "$theme/dev/scss/header-footer.scss:$theme/assets/css/header-footer.css"
# The plugin sits in a sub-folder and links to code outside it, so copy the linked files too.
copy="$(find "$site/sqlite" -name db.copy | head -1)"
cp -rL "$(dirname "$copy")" "$content/plugins/sqlite-database-integration"
sed -e "s#{SQLITE_IMPLEMENTATION_FOLDER_PATH}#$content/plugins/sqlite-database-integration#" -e "s#{SQLITE_PLUGIN}#sqlite-database-integration/load.php#" "$copy" > "$content/db.php"
"$here/build-zip.sh" >/dev/null
python3 -m zipfile -e "$here/../dist/phone-advisor.zip" "$content/plugins/"
# Sends pretty addresses to WordPress and real files to PHP's test server.
printf '%s\n' '<?php' '$f = __DIR__ . parse_url($_SERVER["REQUEST_URI"], PHP_URL_PATH);' 'if (is_file($f)) { return false; }' '$_SERVER["SCRIPT_NAME"] = "/index.php";' 'require __DIR__ . "/index.php";' > "$site/wp/router.php"

wp config create --dbname=test --dbuser=test --dbpass=test --skip-check --extra-php <<'PHP'
define('PHONE_ADVISOR_TODAY', '2026-12-24');
define('WP_HTTP_BLOCK_EXTERNAL', true);
define('DISABLE_WP_CRON', true);
PHP
wp core install --url=localhost:8099 --title='Phone Advisor test' --admin_user=admin --admin_password=test --admin_email=test@example.com --skip-email
wp theme activate hello-elementor
wp rewrite structure '/%postname%/'
wp plugin activate phone-advisor
