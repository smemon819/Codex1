# Phone advisor engine

Scores phones, decides which updates are safe to publish, and picks the finder results. It has no WordPress code and never uses the internet.

    composer install
    vendor/bin/phpunit tests                 # run all tests
    php bin/find.php 100000 battery          # budget in PKR, main need
    php bin/find.php 200000 camera 5g        # only 5G phones

Needs: `camera`, `gaming`, `battery`, `long_life`, `parents`, `student_work`.

Prices older than 14 days are hidden, so with old data the finder shows nothing. To try it on the pilot data later, give the pilot date: `php bin/find.php 100000 battery any 2026-12-24`.

A phone sold in several sizes is one entry in `data/phones.json` with a `variants` list. `Phone::fromModel()` turns it into one record per size, and the finder shows only the best size of each phone.

Always run `Checker::check()` before saving a record. `Scorer` and `Finder` expect records that passed it.
