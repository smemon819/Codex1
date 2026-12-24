# Phone Advisor WordPress Plugin Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Turn the engine and the 30 checked phones into a working WordPress site with English and Urdu pages, prices from several shops, filters, a finder and an approval list.

**Architecture:** One plugin, `plugin/phone-advisor/`, with the engine copied inside it when the zip is built. Live phones and the change history sit in two own tables. Every save goes through `Store::propose()`, which runs the engine's checker and publishes, holds or rejects. Pages are drawn on the server, so they work without JavaScript and load fast on slow phones.

**Tech Stack:** PHP 8.3, WordPress 7.2, Hello Elementor as the theme, no paid plugins, no build tools. PHPUnit 11.5 for the engine, WP-CLI and Playwright for the plugin.

**Spec:** `docs/superpowers/specs/2026-12-24-phone-advisor-design.md`

**Tested before writing:** the code blocks in tasks 1, 3 and 4 were run on 2026-12-24 with WordPress 7.2 and the 30 phones. Page templates (tasks 5 to 9) are listed by content and tests, and their code is written in the task.

## Price sources

| Source | New or used | How the price gets in | Why |
|---|---|---|---|
| PriceOye | New | Collector reads it (plan 3) | `robots.txt` allows product pages |
| Mega.pk | New | Collector reads it (plan 3) | `robots.txt` allows product pages. Each size has its own page with price, stock and "PTA Approved" |
| Samsung Store | New, Samsung only | Collector reads it (plan 3) | `robots.txt` allows it |
| Techroid | New | Collector reads it (plan 3) | `robots.txt` allows everything. Pages say "PTA Approved" and "1 year". Its terms bar copying "content" without permission and do not name prices, so copy no text or photos |
| Shophive | New | Collector reads it (plan 3) | `robots.txt` has no rules. Its product pages do not say if a phone is PTA approved, so its price is shown with a note and never sets the finder's price |
| Advance Telecom | New, only itel and Tecno from our list | Collector reads it (plan 3) | `robots.txt` allows product pages. Its terms do not limit price use |
| Mistore | New, Xiaomi only | Button only | The site asks every visitor to pass a robot check. We do not go around it |
| Telemart | New | Button only | Same robot check. Trustpilot also has many refund complaints |
| Bawany Mobile | New | Button only | Its site shows no prices. Orders go through phone or WhatsApp |
| Daraz | New | "See price on Daraz" button only | Its terms, read on 2026-12-24, ban "any collection and use of any product listings, descriptions, or prices" without permission. This covers typing prices by hand too |
| OLX | Used | "See used prices on OLX" button. A range typed by a person only after the owner has read OLX's terms and they allow it | On 2026-12-24 OLX refused our automated visit (error 401), so we could not read its terms. It has taken legal action over automated access |
| Facebook Marketplace | Used | "Search on Facebook" button only | Meta limits automated collection, and we found no official listing API |

Robots rules are not the same as a site's terms. Read the terms of PriceOye, Mega.pk, Shophive and the Samsung Store before plan 3 runs on a schedule.

## Global Constraints

- PHP 8.3, `declare(strict_types=1);` in every file.
- Escape on output with `esc_html`, `esc_attr` and `esc_url`. Use `$wpdb->prepare` for every value in SQL.
- Admin actions need `manage_options` and a nonce.
- English and Urdu are never on the same page. Urdu pages use `dir="rtl"`. Prices, sizes and model names sit in `<bdi dir="ltr">`.
- Every price shows its shop and date. Prices older than 14 days and used ranges older than 30 days are hidden.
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

### Task 1: Engine: shop prices, used prices, filters and labels

**Files:** create `engine/src/{Offers,Used,Filter,Labels}.php` and `engine/tests/{Offers,Used,Filter,Labels}Test.php`; modify `engine/src/Phone.php`, `engine/src/Checker.php`.

**Interfaces:**
- Produces: `Offers::visible(array $offers, DateTimeImmutable $today): array`, `Offers::errors(array $offer): array`, `Offers::holds(array $old, array $new): array`, `Used::errors(array $used, int $newPrice): array`, `Used::isFresh(array $used, DateTimeImmutable $today): bool`, `Filter::apply(array $phones, array $wants, DateTimeImmutable $today): array{sizes, unknown}`, `Offers::best(array $offers, DateTimeImmutable $today): ?array`, `Offers::linksFor(string $brand): array`, `Labels::pick(Phone $phone, array $scores): array{best, strongest, weak}`, `Phone::fromModel(array $row, ?DateTimeImmutable $today = null): array`.
- An offer is `{shop, price, stock, pta, url, checked}`. With `$today`, the best shop's price becomes `shop_price`, so the scorer and finder need no change.
- New facts: `screen_type` (`amoled` or `lcd`), `zoom`, `memory_card`, `nfc` (true or false).

- [x] **Step 1: Write the failing tests**

`engine/tests/OffersTest.php`

```php
<?php
declare(strict_types=1);

namespace PhoneAdvisor\Tests;

use PhoneAdvisor\Checker;
use PhoneAdvisor\Offers;
use PhoneAdvisor\Phone;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class OffersTest extends TestCase
{
    private static function offer(string $shop, int $price, array $change = []): array
    {
        return $change + ['shop' => $shop, 'price' => $price, 'stock' => 'in_stock', 'pta' => true, 'url' => 'https://www.' . Offers::SHOPS[$shop]['site'] . '/x', 'checked' => '2026-12-24'];
    }

    private static function shops(array $offers): array
    {
        return array_column(Offers::visible($offers, new \DateTimeImmutable('2026-12-24')), 'shop');
    }

    public function testInStockFirstThenCheapest(): void
    {
        self::assertSame(['mega', 'priceoye', 'samsung'], self::shops([
            self::offer('samsung', 80000, ['stock' => 'out_of_stock']), self::offer('priceoye', 95000), self::offer('mega', 93000),
        ]));
    }

    public function testOldAndNonPtaOffersAreHidden(): void
    {
        self::assertSame(['mega'], self::shops([
            self::offer('priceoye', 90000, ['checked' => '2026-12-09']), self::offer('samsung', 70000, ['pta' => false]), self::offer('mega', 93000),
        ]));
    }

    public function testAShopThatDoesNotStatePtaIsShownButNeverSetsThePrice(): void
    {
        $offers = [self::offer('shophive', 80000, ['pta' => null]), self::offer('priceoye', 90000)];
        self::assertSame([], Offers::errors($offers[0]));
        self::assertSame(['shophive', 'priceoye'], self::shops($offers));
        self::assertSame('priceoye', Offers::best($offers, new \DateTimeImmutable('2026-12-24'))['shop']);
        self::assertNull(Offers::best([$offers[0]], new \DateTimeImmutable('2026-12-24')));
    }

    public function testLinkOnlyShopsFollowTheBrand(): void
    {
        self::assertSame(['daraz', 'mistore', 'telemart'], array_keys(Offers::linksFor('Xiaomi')));
        self::assertSame(['daraz', 'telemart', 'bawany'], array_keys(Offers::linksFor('OPPO')));
        self::assertSame([], array_intersect_key(Offers::LINKS, Offers::SHOPS));
    }

    #[DataProvider('broken')]
    public function testBrokenOfferIsReported(array $change): void
    {
        self::assertNotSame([], Offers::errors($change + self::offer('mega', 93000)));
    }

    public static function broken(): array
    {
        return [
            'unknown shop' => [['shop' => 'olx']],
            'link to another site' => [['url' => 'https://evil.example/mega.pk']],
            'not https' => [['url' => 'http://www.mega.pk/x']],
            'price as text' => [['price' => '93000']],
            'PTA status as text' => [['pta' => 'yes']],
            'impossible date' => [['checked' => '2026-02-30']],
        ];
    }

    public function testHoldsABigMoveInOneShop(): void
    {
        self::assertSame(['Mega.pk price changed by 10% or more'], Offers::holds([self::offer('mega', 100000)], [self::offer('mega', 90000)]));
        self::assertSame([], Offers::holds([self::offer('mega', 100000)], [self::offer('mega', 90001)]));
    }

    public function testHoldsAPriceThatLooksTooGood(): void
    {
        self::assertSame(['Samsung Store is more than 25% cheaper than every other shop'], Offers::holds([], [self::offer('samsung', 74999), self::offer('mega', 100000)]));
        self::assertSame([], Offers::holds([], [self::offer('samsung', 75000), self::offer('mega', 100000)]));
    }

    public function testBestShopSetsThePriceTheFinderUses(): void
    {
        $row = json_decode(file_get_contents(__DIR__ . '/../data/phones.json'), true)[0];
        $row['variants'][0]['offers'] = [self::offer('priceoye', 29999), self::offer('mega', 27000)];
        $phone = Phone::fromModel($row, new \DateTimeImmutable('2026-12-24'))[0];
        self::assertSame(27000, $phone->get('shop_price'));
        self::assertSame('in_stock', $phone->get('stock'));
    }

    public function testAnotherShopBecomingCheapestIsNotHeld(): void
    {
        $row = json_decode(file_get_contents(__DIR__ . '/../data/phones.json'), true)[0];
        $row['variants'][0]['offers'] = [self::offer('priceoye', 27500), self::offer('mega', 27000)];
        $old = Phone::fromModel($row, new \DateTimeImmutable('2026-12-24'))[0];
        $row['variants'][0]['offers'][0]['price'] = 26500;
        $new = Phone::fromModel($row, new \DateTimeImmutable('2026-12-24'))[0];
        self::assertSame(26500, $new->get('shop_price'));
        self::assertSame(['decision' => 'publish', 'reasons' => []], Checker::check($old, $new));
    }
}
```

`engine/tests/UsedTest.php`

```php
<?php
declare(strict_types=1);

namespace PhoneAdvisor\Tests;

use PhoneAdvisor\Used;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class UsedTest extends TestCase
{
    private const GOOD = ['low' => 50000, 'high' => 58000, 'ads' => 5, 'checked' => '2026-12-24'];

    public function testGoodRange(): void
    {
        self::assertSame([], Used::errors(self::GOOD, 69995));
    }

    #[DataProvider('bad')]
    public function testBadRange(array $change): void
    {
        self::assertCount(1, Used::errors($change + self::GOOD, 69995));
    }

    public static function bad(): array
    {
        return [[['low' => 60000]], [['high' => 69995]], [['ads' => 4]], [['checked' => '2026-13-01']], [['low' => '50000']]];
    }

    public function testExpiresAfterThirtyDays(): void
    {
        self::assertTrue(Used::isFresh(self::GOOD, new \DateTimeImmutable('2027-01-23')));
        self::assertFalse(Used::isFresh(self::GOOD, new \DateTimeImmutable('2027-01-24')));
    }
}
```

`engine/tests/FilterTest.php`

```php
<?php
declare(strict_types=1);

namespace PhoneAdvisor\Tests;

use PhoneAdvisor\Filter;
use PHPUnit\Framework\TestCase;

final class FilterTest extends TestCase
{
    private static function apply(array $phones, array $wants): array
    {
        $result = Filter::apply($phones, $wants, new \DateTimeImmutable('2026-12-24'));
        return [array_map(fn (array $sizes) => array_column($sizes, 'id'), $result['sizes']), $result['unknown']];
    }

    public function testOneSizeMustPassEveryFilter(): void
    {
        $small = Make::phone('a-8-128', ['ram_gb' => 8, 'storage_gb' => 128, 'shop_price' => 60000], model: 'a');
        $big = Make::phone('a-12-256', ['ram_gb' => 12, 'storage_gb' => 256, 'shop_price' => 90000], model: 'a');
        self::assertSame([[], 0], self::apply([$small, $big], ['ram' => 12, 'max' => 70000]));
        self::assertSame([['a' => ['a-12-256']], 0], self::apply([$small, $big], ['ram' => 12, 'max' => 90000]));
    }

    public function testAnUnknownFeatureIsLeftOutAndCounted(): void
    {
        $phones = [Make::phone('yes', ['nfc' => true]), Make::phone('no', ['nfc' => false]), Make::phone('unknown')];
        self::assertSame([['yes' => ['yes']], 1], self::apply($phones, ['features' => ['nfc']]));
    }

    public function testAPhoneThatFailsAnotherFilterIsNotCountedAsUnknown(): void
    {
        self::assertSame([[], 0], self::apply([Make::phone('a', ['ois' => false])], ['features' => ['nfc', 'ois']]));
    }

    public function testA4gPhoneHasNoUnknownBands(): void
    {
        self::assertSame([[], 0], self::apply([Make::phone('a')], ['features' => ['5g_confirmed']]));
        self::assertSame([[], 1], self::apply([Make::phone('a', ['network' => '5G'])], ['features' => ['5g_confirmed']]));
    }

    public function testBudgetIgnoresOldPrices(): void
    {
        self::assertSame([[], 0], self::apply([Make::phone('a', checked: '2026-12-09')], ['max' => 200000]));
    }

    public function testBrandIgnoresCapitals(): void
    {
        self::assertSame([['a' => ['a']], 0], self::apply([Make::phone('a'), Make::phone('b', brand: 'Oppo')], ['brand' => ['samsung']]));
    }
}
```

`engine/tests/LabelsTest.php`

```php
<?php
declare(strict_types=1);

namespace PhoneAdvisor\Tests;

use PhoneAdvisor\Labels;
use PhoneAdvisor\Phone;
use PhoneAdvisor\Scorer;
use PHPUnit\Framework\TestCase;

final class LabelsTest extends TestCase
{
    public function testLabelsOnTheCollectedPhones(): void
    {
        $rows = json_decode(file_get_contents(__DIR__ . '/../data/phones.json'), true, flags: JSON_THROW_ON_ERROR);
        $phones = array_merge(...array_map(fn (array $r) => Phone::fromModel($r), $rows));
        $scores = Scorer::scoreAll($phones, 2026);
        $labels = [];
        foreach ($phones as $phone) {
            $labels[$phone->id] = Labels::pick($phone, $scores[$phone->id]);
        }
        self::assertSame(['best' => ['longevity', 'fiveg', 'durability'], 'strongest' => null, 'weak' => 'heat'], $labels['galaxy-a57-8-256']);
        self::assertContains('battery', $labels['edge-70-fusion-12-256']['best']);
        self::assertSame('durability', $labels['moto-g37-4-128']['strongest']);
        self::assertSame([], $labels['itel-city-300i-6-128']['best']);
    }

    public function testAHighScoreWithUnknownFactsGetsNoLabel(): void
    {
        $phone = Make::phone('a');
        self::assertSame(['best' => [], 'strongest' => null, 'weak' => null], Labels::pick($phone, array_fill_keys(Scorer::NAMES, 9.0)));
    }
}
```

- [x] **Step 2: Run them.** `cd engine && vendor/bin/phpunit tests`. Expected: errors such as `Class "PhoneAdvisor\Offers" not found`.
- [x] **Step 3: Add the four classes**

`engine/src/Offers.php`

```php
<?php
declare(strict_types=1);

namespace PhoneAdvisor;

/** Prices of one exact size in different shops. */
final class Offers
{
    public const FRESH_DAYS = 14;

    /** Shops we may show. Add a shop only when its terms allow showing its prices. */
    public const SHOPS = [
        'priceoye' => ['name' => 'PriceOye', 'site' => 'priceoye.pk'],
        'mega' => ['name' => 'Mega.pk', 'site' => 'mega.pk'],
        'samsung' => ['name' => 'Samsung Store', 'site' => 'samsung.com'],
        'techroid' => ['name' => 'Techroid', 'site' => 'techroid.com'],
        'shophive' => ['name' => 'Shophive', 'site' => 'shophive.com'],
        'advance' => ['name' => 'Advance Telecom', 'site' => 'advancetelecom.com.pk'],
    ];

    /** Shops we link to without a price: their terms or their site stop us reading prices, or they show none. Empty brands means all. */
    public const LINKS = [
        'daraz' => ['name' => 'Daraz', 'url' => 'https://www.daraz.pk/', 'brands' => []],
        'mistore' => ['name' => 'Mistore', 'url' => 'https://mistore.pk/', 'brands' => ['Xiaomi']],
        'telemart' => ['name' => 'Telemart', 'url' => 'https://telemart.pk/', 'brands' => []],
        'bawany' => ['name' => 'Bawany Mobile', 'url' => 'https://www.bawanymobile.com/shop', 'brands' => ['Infinix', 'Oppo', 'Realme', 'Samsung', 'Tecno', 'Vivo']],
    ];

    /** @return list<string> problems that make an offer unusable */
    public static function errors(array $offer): array
    {
        $shop = self::SHOPS[$offer['shop'] ?? ''] ?? null;
        if ($shop === null) {
            return ['unknown shop'];
        }
        $errors = [];
        $host = preg_replace('/^www\./', '', (string) parse_url((string) ($offer['url'] ?? ''), PHP_URL_HOST));
        if (!str_starts_with((string) ($offer['url'] ?? ''), 'https://') || $host !== $shop['site']) {
            $errors[] = "{$shop['name']} link is not on {$shop['site']}";
        }
        if (!is_int($offer['price'] ?? null) || $offer['price'] <= 0) {
            $errors[] = "{$shop['name']} price is not valid";
        }
        if (!in_array($offer['stock'] ?? null, Phone::STOCK, true)) {
            $errors[] = "{$shop['name']} stock is not a known value";
        }
        // null means the shop does not say. A missing key means nobody looked.
        if (!array_key_exists('pta', $offer) || !in_array($offer['pta'], [true, false, null], true)) {
            $errors[] = "{$shop['name']} PTA status is missing";
        }
        if (!preg_match('/^(\d{4})-(\d\d)-(\d\d)$/', (string) ($offer['checked'] ?? ''), $d) || !checkdate((int) $d[2], (int) $d[3], (int) $d[1])) {
            $errors[] = "{$shop['name']} date is not valid";
        }
        return $errors;
    }

    /**
     * Offers to show: fresh and not marked non-PTA, in stock first, then cheapest.
     *
     * @param list<array<string, mixed>> $offers
     * @return list<array<string, mixed>>
     */
    public static function visible(array $offers, \DateTimeImmutable $today): array
    {
        $offers = array_filter($offers, function (array $o) use ($today): bool {
            $age = (new \DateTimeImmutable($o['checked']))->diff($today);
            return $o['pta'] !== false && !$age->invert && $age->days <= self::FRESH_DAYS;
        });
        usort($offers, fn (array $a, array $b) => [$a['stock'] !== 'in_stock', $a['price'], $a['shop']] <=> [$b['stock'] !== 'in_stock', $b['price'], $b['shop']]);
        return $offers;
    }

    /**
     * The offer that sets the phone's price. It must come from a shop that says the phone is PTA approved.
     *
     * @param list<array<string, mixed>> $offers
     * @return ?array<string, mixed>
     */
    public static function best(array $offers, \DateTimeImmutable $today): ?array
    {
        return array_values(array_filter(self::visible($offers, $today), fn (array $o) => $o['pta'] === true))[0] ?? null;
    }

    /** @return array<string, array{name: string, url: string, brands: list<string>}> */
    public static function linksFor(string $brand): array
    {
        return array_filter(self::LINKS, fn (array $l) => !$l['brands'] || in_array(strtolower($brand), array_map(strtolower(...), $l['brands']), true));
    }

    /**
     * Reasons for a person to look: a big move in one shop, or one shop far cheaper than the others.
     *
     * @param list<array<string, mixed>> $old
     * @param list<array<string, mixed>> $new
     * @return list<string>
     */
    public static function holds(array $old, array $new): array
    {
        $before = array_column($old, 'price', 'shop');
        $holds = [];
        foreach ($new as $offer) {
            $name = self::SHOPS[$offer['shop']]['name'];
            $was = $before[$offer['shop']] ?? null;
            if ($was !== null && abs($offer['price'] - $was) * 10 >= $was) {
                $holds[] = "$name price changed by 10% or more";
            }
            $others = array_column(array_filter($new, fn (array $o) => $o['shop'] !== $offer['shop'] && $o['stock'] === 'in_stock'), 'price');
            if ($others && $offer['stock'] === 'in_stock' && $offer['price'] * 4 < min($others) * 3) {
                $holds[] = "$name is more than 25% cheaper than every other shop";
            }
        }
        return $holds;
    }
}
```

`engine/src/Used.php`

```php
<?php
declare(strict_types=1);

namespace PhoneAdvisor;

/** A used price range that a person typed after looking at real ads. */
final class Used
{
    public const MIN_ADS = 5;
    public const FRESH_DAYS = 30;

    /** @return list<string> */
    public static function errors(array $used, int $newPrice): array
    {
        $errors = [];
        [$low, $high, $ads] = [$used['low'] ?? null, $used['high'] ?? null, $used['ads'] ?? null];
        if (!is_int($low) || !is_int($high) || $low <= 0 || $low > $high) {
            $errors[] = 'used price range is not valid';
        } elseif ($high >= $newPrice) {
            $errors[] = 'used price is not below the new price';
        }
        if (!is_int($ads) || $ads < self::MIN_ADS) {
            $errors[] = 'look at ' . self::MIN_ADS . ' or more ads first';
        }
        if (!preg_match('/^(\d{4})-(\d\d)-(\d\d)$/', (string) ($used['checked'] ?? ''), $d) || !checkdate((int) $d[2], (int) $d[3], (int) $d[1])) {
            $errors[] = 'used price date is not valid';
        }
        return $errors;
    }

    public static function isFresh(array $used, \DateTimeImmutable $today): bool
    {
        $age = (new \DateTimeImmutable($used['checked']))->diff($today);
        return !$age->invert && $age->days <= self::FRESH_DAYS;
    }
}
```

`engine/src/Filter.php`

```php
<?php
declare(strict_types=1);

namespace PhoneAdvisor;

/** The phone list filters. A phone matches only if one single size passes every filter. */
final class Filter
{
    public const FEATURES = [
        '5g' => ['network', '5G'],
        '5g_confirmed' => ['bands_5g', ['n78', 'n41']],
        'amoled' => ['screen_type', 'amoled'],
        'ois' => ['ois', true],
        'ultrawide' => ['ultrawide', true],
        'zoom' => ['zoom', true],
        'memory_card' => ['memory_card', true],
        'nfc' => ['nfc', true],
        'fast_charge' => ['charge_watts', 45],
        'water' => ['water_rating', 67],
        'long_updates' => ['updates_until', null],
    ];

    /**
     * @param list<Phone> $phones
     * @param array{brand?: list<string>, min?: int, max?: int, ram?: int, storage?: int, in_stock?: bool, features?: list<string>} $wants
     * @return array{sizes: array<string, list<Phone>>, unknown: int} matching sizes by model, and how many phones were left out only because a fact is not confirmed
     */
    public static function apply(array $phones, array $wants, \DateTimeImmutable $today): array
    {
        $sizes = $unsure = [];
        foreach ($phones as $phone) {
            $result = self::matches($phone, $wants, $today);
            if ($result === true) {
                $sizes[$phone->model][] = $phone;
            } elseif ($result === null) {
                $unsure[$phone->model] = true;
            }
        }
        return ['sizes' => $sizes, 'unknown' => count(array_diff_key($unsure, $sizes))];
    }

    /** True or false, or null when it fails only because a fact is unknown. */
    private static function matches(Phone $phone, array $wants, \DateTimeImmutable $today): ?bool
    {
        $brands = array_map(strtolower(...), $wants['brand'] ?? []);
        $price = $phone->hasFreshPrice($today) ? $phone->get('shop_price') : null;
        $priced = isset($wants['min']) || isset($wants['max']);
        if (($brands && !in_array(strtolower($phone->brand), $brands, true))
            || ($phone->get('ram_gb') ?? 0) < ($wants['ram'] ?? 0)
            || ($phone->get('storage_gb') ?? 0) < ($wants['storage'] ?? 0)
            || (!empty($wants['in_stock']) && $phone->get('stock') !== 'in_stock')
            || ($priced && ($price === null || $price < ($wants['min'] ?? 0) || $price > ($wants['max'] ?? PHP_INT_MAX)))
        ) {
            return false;
        }
        $sure = true;
        foreach ($wants['features'] ?? [] as $feature) {
            [$fact, $need] = self::FEATURES[$feature] ?? throw new \InvalidArgumentException("Unknown feature: $feature");
            $value = $phone->get($fact);
            if ($value === null) {
                // A 4G phone has no 5G bands to confirm, so it fails instead of being unknown.
                if ($feature === '5g_confirmed' && $phone->get('network') === '4G') {
                    return false;
                }
                $sure = false;
                continue;
            }
            $ok = match (true) {
                $feature === 'long_updates' => $value >= (int) $today->format('Y') + 5,
                is_array($need) => (bool) array_intersect($need, $value),
                is_int($need) => $value >= $need,
                default => $value === $need,
            };
            if (!$ok) {
                return false;
            }
        }
        return $sure ? true : null;
    }
}
```

`engine/src/Labels.php`

```php
<?php
declare(strict_types=1);

namespace PhoneAdvisor;

/** "Best for" and "Not good for" labels. They come only from the scores, by fixed rules. */
final class Labels
{
    private const FACTS = [
        'camera' => ['sensor_size', 'ois', 'ultrawide', 'video_lines', 'camera_review'],
        'performance' => ['benchmark', 'ram_gb', 'storage_speed'],
        'battery' => ['battery_mah', 'charge_watts', 'wifi_hours'],
        'heat' => ['max_temp_c'],
        'durability' => ['glass', 'water_rating'],
        'longevity' => ['updates_until'],
        'fiveg' => ['network', 'bands_5g'],
    ];

    /**
     * @param array<string, float|string> $scores one row of Scorer::scoreAll()
     * @return array{best: list<string>, strongest: ?string, weak: ?string} strongest is set only when no score earns "best"
     */
    public static function pick(Phone $phone, array $scores): array
    {
        $known = [];
        foreach (self::FACTS as $name => $facts) {
            $have = count(array_filter($facts, fn (string $f) => $phone->get($f) !== null));
            if ($have / count($facts) >= 0.75) {
                $known[$name] = $scores[$name];
            }
        }
        arsort($known);
        $best = array_slice(array_keys(array_filter($known, fn (float $s) => $s >= 7)), 0, 3);
        $weak = array_key_last($known);
        $strongest = $best ? null : array_key_first(array_filter($known, fn (float $s) => $s >= 4));
        return ['best' => $best, 'strongest' => $strongest, 'weak' => $weak !== null && $known[$weak] <= 3 ? $weak : null];
    }
}
```

- [x] **Step 4: Change `Phone` and `Checker`**

```diff
--- engine/src/Phone.php
+++ engine/src/Phone.php
@@ -15,4 +15,5 @@
      * @param array<string, array{value: mixed, source: string, checked: string}> $facts
      * @param list<array{key: string, status: string, owners: int, sources: list<string>}> $issues
+     * @param list<array{shop: string, price: int, stock: string, pta: bool, url: string, checked: string}> $offers
      */
     public function __construct(
@@ -24,4 +25,5 @@
         public readonly array $issues = [],
         ?string $model = null,
+        public readonly array $offers = [],
     ) {
         $this->model = $model ?? $id;
@@ -36,5 +38,5 @@
             }
         }
-        return new self($row['id'], $row['name'], $row['brand'], $row['variant'], $row['facts'], $row['issues'] ?? [], $row['model'] ?? null);
+        return new self($row['id'], $row['name'], $row['brand'], $row['variant'], $row['facts'], $row['issues'] ?? [], $row['model'] ?? null, $row['offers'] ?? []);
     }
 
@@ -43,7 +45,9 @@
      *
      * @param array<string, mixed> $row
+     * With $today, the shop price and stock become those of the best shop that day.
+     *
      * @return list<self>
      */
-    public static function fromModel(array $row): array
+    public static function fromModel(array $row, ?\DateTimeImmutable $today = null): array
     {
         if (empty($row['variants'])) {
@@ -55,8 +59,13 @@
                 throw new \InvalidArgumentException('Variant must look like "8GB + 256GB" in ' . $row['id']);
             }
+            $offer = $today ? Offers::best($variant['offers'] ?? [], $today) : null;
+            foreach ($offer ? ['shop_price' => 'price', 'stock' => 'stock'] : [] as $fact => $key) {
+                $variant['facts'][$fact] = ['value' => $offer[$key], 'source' => $offer['url'], 'checked' => $offer['checked']];
+            }
             $phones[] = self::fromArray([
                 'id' => "{$row['id']}-{$size[1]}-{$size[2]}",
                 'model' => $row['id'],
                 'variant' => $variant['variant'],
+                'offers' => $variant['offers'] ?? [],
                 'facts' => $variant['facts'] + $row['facts'],
             ] + $row);
```

```diff
--- engine/src/Checker.php
+++ engine/src/Checker.php
@@ -68,4 +68,7 @@
             }
         }
+        foreach ($phone->offers as $offer) {
+            array_push($errors, ...Offers::errors($offer));
+        }
         foreach ($phone->issues as $issue) {
             if (!isset($issue['key'], $issue['status'], $issue['owners'], $issue['sources']) || !is_int($issue['owners']) || !is_array($issue['sources'])) {
@@ -93,5 +96,6 @@
             $holds[] = 'variant changed';
         } else {
-            foreach (['list_price', 'shop_price'] as $name) {
+            // With offers, the cheapest shop may change from week to week. Offers::holds() compares each shop with itself.
+            foreach ($new->offers ? ['list_price'] : ['list_price', 'shop_price'] as $name) {
                 $before = $old->get($name);
                 $sameSource = self::host($old->facts[$name]['source']) === self::host($new->facts[$name]['source']);
@@ -111,4 +115,5 @@
             }
         }
+        array_push($holds, ...Offers::holds($old->offers ?? [], $new->offers));
         $list = $new->get('list_price');
         if (abs($list - $new->get('shop_price')) * 4 > $list) {
@@ -139,5 +144,6 @@
             $ok = match ($name) {
                 'list_price', 'shop_price', 'stock', 'network' => true,
-                'ois', 'ultrawide' => is_bool($value),
+                'ois', 'ultrawide', 'zoom', 'memory_card', 'nfc' => is_bool($value),
+                'screen_type' => in_array($value, ['amoled', 'lcd'], true),
                 'glass' => is_string($value) && isset(Scorer::GLASS[$value]),
                 'storage_speed' => is_string($value) && isset(Scorer::STORAGE[$value]),
```

`array_map(Phone::fromModel(...), $rows)` still works, because the second argument is optional.

- [x] **Step 5: Run all tests.** Expected: `OK (93 tests, ...)`.
- [x] **Step 6: Commit** `Add shop prices, used prices, filters and labels to the engine`

### Task 2: Data: second shop and the missing filter facts

**Files:** modify `pilot/phones.json`, `engine/bin/import-pilot.php`; create `engine/bin/export-site.php`, `engine/data/site.json`, `engine/tests/SiteDataTest.php`.

**Interfaces:**
- Produces `engine/data/site.json`: a list of engine rows, each with `text: {en: {...}, ur: {...}}` holding the keys in `Store::TEXTS`, and `offers` in every variant. Task 3 imports this file.

- [ ] **Step 1: Write `SiteDataTest`.** It loads `site.json` and checks: 30 phones and 49 sizes; every offer gives `[]` from `Offers::errors()`; every text key is filled in both languages; `screen_type` is known for all 30; `Checker::check(null, $size)` never returns `reject`.
- [ ] **Step 2: Run it.** Expected: fails, because `site.json` does not exist.
- [ ] **Step 3: Collect the facts.** `screen_type` comes from the `quick.screen` text. Read `memory_card`, `nfc` and `zoom` from the saved spec pages. When WhatMobile says NFC is "market/region dependent", leave `nfc` out: it is not confirmed for Pakistan.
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

- [ ] **Step 5: Write `export-site.php`.** It joins the engine rows, which already hold the offers, with the texts from `pilot/phones.json`.
- [ ] **Step 6: Run all tests, then commit** `Add Mega.pk prices and filter facts`

### Task 3: Plugin start file, tables, checked saves, undo and import

**Files:** create `plugin/phone-advisor/phone-advisor.php`, `src/Store.php`, `src/Command.php`, `plugin/bin/test-site.sh`, `plugin/tests/store.php`.

**Interfaces:**
- Consumes: `site.json`, `Checker::check()`, `Phone::fromModel()`.
- Produces: `Store::all(): array<string, array>`, `Store::propose(array $row, DateTimeImmutable $today): array{decision, reasons}`, `Store::changes(string $status, int $limit = 50): array`, `Store::approve(int $id): bool`, `Store::refuse(int $id): bool`, `Store::undo(int $id): bool`.
- Change status is one of `held`, `published`, `refused`, `replaced`, `undone`.

- [ ] **Step 1: Write `plugin/bin/test-site.sh`.** It clones tag 7.2 of `github.com/WordPress/WordPress`, adds `github.com/WordPress/sqlite-database-integration` as a plugin, fills the two placeholders in its `db.copy` to make `wp-content/db.php`, installs with WP-CLI, links the plugin in and activates it. No MySQL is needed. Task 11 repeats the tests on MySQL.
- [ ] **Step 2: Write the test**, run with `wp eval-file plugin/tests/store.php engine/data/phones.json pilot/phones.json`

```php
<?php
use PhoneAdvisor\Wp\Store;
$t=new DateTimeImmutable('2026-12-24'); $eng=json_decode(file_get_contents($args[0]),true); $pilot=array_column(json_decode(file_get_contents($args[1]),true)['phones'],null,'id');
function ok($n,$c){echo $c?'ok   ':'FAIL ',$n,"\n";}
$rows=[]; foreach($eng as $r){$p=$pilot[$r['id']]; foreach(['en','ur'] as $l){foreach(Store::TEXTS as $x){$r['text'][$l][$x]=$p[$x.'_'.$l]??$p['quick'][$x.'_'.$l];}} $rows[$r['id']]=$r;}
$n=0; foreach($rows as $r){$x=Store::propose($r,$t); $n+=$x['decision']==='hold'; if($x['decision']==='reject')print_r($x);} ok('30 new phones held',$n===30&&Store::all()===[]);
foreach(Store::changes('held') as $c) Store::approve((int)$c->id); ok('approved',count(Store::all())===30);
$r=$rows['redmi-note-15']; ok('Urdu kept',Store::all()['redmi-note-15']['text']['ur']===$r['text']['ur']);
$r['variants'][0]['facts']['shop_price']['value']=69500; ok('small price change publishes',Store::propose($r,$t)['decision']==='publish'&&Store::all()['redmi-note-15']['variants'][0]['facts']['shop_price']['value']===69500);
$c=Store::changes('published')[0]; ok('undo',Store::undo((int)$c->id)&&Store::all()['redmi-note-15']===$rows['redmi-note-15']); ok('undo twice refused',!Store::undo((int)$c->id));
$r['variants'][0]['facts']['shop_price']['value']=50000; $x=Store::propose($r,$t); ok('big change held',$x['decision']==='hold');
$h=Store::changes('held')[0]; $r['variants'][0]['facts']['shop_price']['value']=69000; ok('newer change replaces waiting one',Store::propose($r,$t)['decision']==='publish'&&!Store::approve((int)$h->id));
$r['text']['ur']['buy']=''; ok('missing Urdu rejected',Store::propose($r,$t)['decision']==='reject');
$r=$rows['oppo-a6']; array_pop($r['variants']); ok('removed size held',str_contains(implode(Store::propose($r,$t)['reasons']),'size removed'));
```

- [ ] **Step 3: Run it.** Expected: `Class "PhoneAdvisor\Wp\Store" not found`.
- [ ] **Step 4: Add the start file and `Store`**

`plugin/phone-advisor/phone-advisor.php`

```php
<?php
/**
 * Plugin Name: Phone Advisor
 * Description: Phone pages, price comparison, filters and finder in English and Urdu.
 * Version: 0.1.0
 * Requires at least: 7.0
 * Requires PHP: 8.3
 */
declare(strict_types=1);

defined('ABSPATH') || exit;

const PHONE_ADVISOR_VERSION = '0.1.0';
define('PHONE_ADVISOR_DIR', __DIR__);

spl_autoload_register(function (string $class): void {
    // The more specific prefix comes first.
    foreach (['PhoneAdvisor\\Wp\\' => '/src/', 'PhoneAdvisor\\' => '/engine/src/'] as $prefix => $dir) {
        if (str_starts_with($class, $prefix)) {
            $file = __DIR__ . $dir . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
            if (is_file($file)) {
                require $file;
            }
            return;
        }
    }
});

register_activation_hook(__FILE__, function (): void {
    PhoneAdvisor\Wp\Store::install();
    PhoneAdvisor\Wp\Router::addRules();
    flush_rewrite_rules();
});
register_deactivation_hook(__FILE__, 'flush_rewrite_rules');
PhoneAdvisor\Wp\Router::register();
```

`plugin/phone-advisor/src/Store.php`

```php
<?php
declare(strict_types=1);

namespace PhoneAdvisor\Wp;

use PhoneAdvisor\Checker;
use PhoneAdvisor\Phone;

/** Live phones and the history of every change. Nothing reaches the live table without the checker or a person. */
final class Store
{
    /** Text shown to visitors. Every one needs both languages. */
    public const TEXTS = ['pros', 'cons', 'issues', 'reports', 'buy', 'avoid', 'camera', 'battery_time', 'heat', 'budget'];

    public static function install(): void
    {
        global $wpdb;
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        $charset = $wpdb->get_charset_collate();
        dbDelta("CREATE TABLE {$wpdb->prefix}pa_phones (
            id varchar(60) NOT NULL,
            data longtext NOT NULL,
            updated datetime NOT NULL,
            PRIMARY KEY  (id)
        ) $charset;");
        dbDelta("CREATE TABLE {$wpdb->prefix}pa_changes (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            phone_id varchar(60) NOT NULL,
            old_data longtext NULL,
            new_data longtext NOT NULL,
            reasons text NOT NULL,
            status varchar(12) NOT NULL,
            created datetime NOT NULL,
            decided datetime NULL,
            user_id bigint(20) unsigned NOT NULL DEFAULT 0,
            PRIMARY KEY  (id),
            KEY status (status),
            KEY phone_id (phone_id)
        ) $charset;");
    }

    /** @return array<string, array<string, mixed>> live rows by id */
    public static function all(): array
    {
        global $wpdb;
        $rows = [];
        foreach ($wpdb->get_results("SELECT id, data FROM {$wpdb->prefix}pa_phones ORDER BY id") as $row) {
            $rows[$row->id] = json_decode($row->data, true, flags: JSON_THROW_ON_ERROR);
        }
        return $rows;
    }

    /**
     * Runs the checker on every size, then publishes, holds or rejects the whole phone.
     *
     * @param array<string, mixed> $row
     * @return array{decision: string, reasons: list<string>}
     */
    public static function propose(array $row, \DateTimeImmutable $today): array
    {
        try {
            $sizes = Phone::fromModel($row, $today);
        } catch (\Throwable $e) {
            return ['decision' => 'reject', 'reasons' => [$e->getMessage()]];
        }
        $id = $row['id'];
        if (!preg_match('/^[a-z0-9-]{2,60}$/', $id)) {
            return ['decision' => 'reject', 'reasons' => ['id may use only small letters, numbers and dashes']];
        }
        $live = self::live($id);
        $before = [];
        foreach ($live ? Phone::fromModel($live, $today) : [] as $phone) {
            $before[$phone->id] = $phone;
        }
        $errors = $holds = [];
        foreach (self::TEXTS as $text) {
            foreach (['en', 'ur'] as $lang) {
                if (empty($row['text'][$lang][$text])) {
                    $errors[] = "$text has no text in $lang";
                }
            }
        }
        foreach ($sizes as $size) {
            $result = Checker::check($before[$size->id] ?? null, $size);
            foreach ($result['reasons'] as $reason) {
                $result['decision'] === 'reject' ? $errors[] = "{$size->variant}: $reason" : $holds[] = "{$size->variant}: $reason";
            }
        }
        if ($errors) {
            return ['decision' => 'reject', 'reasons' => $errors];
        }
        foreach (array_diff_key($before, array_column($sizes, null, 'id')) as $gone) {
            $holds[] = "{$gone->variant}: size removed";
        }
        if ($live && $live['text'] !== $row['text']) {
            $holds[] = 'text changed';
        }
        if ($live === $row) {
            return ['decision' => 'publish', 'reasons' => []];
        }
        self::record($id, $live, $row, $holds);
        return ['decision' => $holds ? 'hold' : 'publish', 'reasons' => $holds];
    }

    /** @return list<object> */
    public static function changes(string $status, int $limit = 50): array
    {
        global $wpdb;
        return $wpdb->get_results($wpdb->prepare("SELECT * FROM {$wpdb->prefix}pa_changes WHERE status = %s ORDER BY id DESC LIMIT %d", $status, $limit));
    }

    /** Publishes a held change. Refuses when the live phone has changed since it was proposed. */
    public static function approve(int $id): bool
    {
        $change = self::change($id, 'held');
        if (!$change || self::encode(self::live($change->phone_id)) !== $change->old_data) {
            return false;
        }
        self::write($change->phone_id, $change->new_data);
        return self::decide($id, 'published');
    }

    public static function refuse(int $id): bool
    {
        return self::change($id, 'held') && self::decide($id, 'refused');
    }

    /** Puts back what was live before a published change, only while that change is still the newest. */
    public static function undo(int $id): bool
    {
        global $wpdb;
        $change = self::change($id, 'published');
        if (!$change || self::encode(self::live($change->phone_id)) !== $change->new_data) {
            return false;
        }
        if ($change->old_data === null) {
            $wpdb->delete("{$wpdb->prefix}pa_phones", ['id' => $change->phone_id]);
        } else {
            self::write($change->phone_id, $change->old_data);
        }
        return self::decide($id, 'undone');
    }

    private static function live(string $id): ?array
    {
        global $wpdb;
        $data = $wpdb->get_var($wpdb->prepare("SELECT data FROM {$wpdb->prefix}pa_phones WHERE id = %s", $id));
        return $data === null ? null : json_decode($data, true, flags: JSON_THROW_ON_ERROR);
    }

    /** @param list<string> $holds */
    private static function record(string $id, ?array $old, array $new, array $holds): void
    {
        global $wpdb;
        // A newer proposal replaces the one still waiting, so the approval list never holds two for one phone.
        $wpdb->update("{$wpdb->prefix}pa_changes", ['status' => 'replaced'], ['phone_id' => $id, 'status' => 'held']);
        $now = current_time('mysql', true);
        $wpdb->insert("{$wpdb->prefix}pa_changes", [
            'phone_id' => $id, 'old_data' => self::encode($old), 'new_data' => self::encode($new), 'reasons' => implode("\n", $holds),
            'status' => $holds ? 'held' : 'published', 'created' => $now, 'decided' => $holds ? null : $now,
        ]);
        if (!$holds) {
            self::write($id, self::encode($new));
        }
    }

    private static function write(string $id, string $json): void
    {
        global $wpdb;
        if ($wpdb->replace("{$wpdb->prefix}pa_phones", ['id' => $id, 'data' => $json, 'updated' => current_time('mysql', true)]) === false) {
            throw new \RuntimeException("Could not save $id");
        }
    }

    private static function change(int $id, string $status): ?object
    {
        global $wpdb;
        return $wpdb->get_row($wpdb->prepare("SELECT * FROM {$wpdb->prefix}pa_changes WHERE id = %d AND status = %s", $id, $status));
    }

    private static function decide(int $id, string $status): bool
    {
        global $wpdb;
        return (bool) $wpdb->update("{$wpdb->prefix}pa_changes", ['status' => $status, 'decided' => current_time('mysql', true), 'user_id' => get_current_user_id()], ['id' => $id]);
    }

    private static function encode(?array $row): ?string
    {
        return $row === null ? null : json_encode($row, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    }
}
```

- [ ] **Step 5: Add `Command`.** `wp phone-advisor import <file> [--approve]` proposes every row and prints one line per phone with the decision and reasons. `--approve` publishes the held rows of this file only, for the 30 phones the owner has already checked. A rejected row makes the command end with exit code 1.
- [ ] **Step 6: Run the test.** Expected: 10 lines starting with `ok`, none with `FAIL`.
- [ ] **Step 7: Commit** `Add the plugin with checked saves, approval and undo`

### Task 4: Addresses, languages and search engine tags

**Files:** create `plugin/phone-advisor/src/Router.php`, `plugin/tests/pages.js`.

**Interfaces:**
- Consumes: `Store::all()`.
- Produces: `Router::url(string $page, string $lang, string $id = ''): string`, and calls `View::render(string $page, string $lang, array $phones): string`.

- [ ] **Step 1: Write `pages.js`** (Playwright). For the phone, list, finder, compare and used pages in both languages: status 200; right `lang` and `dir`; one canonical link; three hreflang links; the language link opens the same page in the other language; no sideways scroll at 360 px. An unknown phone gives 404. `/phones/?brand=samsung` has `noindex`; `/phones/?fbclid=1` does not.
- [ ] **Step 2: Run it.** Expected: every page gives 404.
- [ ] **Step 3: Add `Router`** and a `View` that returns only the page heading

```php
<?php
declare(strict_types=1);

namespace PhoneAdvisor\Wp;

/** Public addresses. Every page exists once in English and once in Urdu, under /ur/. */
final class Router
{
    /** Page => address without the language part. */
    public const PAGES = ['list' => 'phones', 'finder' => 'find-a-phone', 'compare' => 'compare-phones', 'used' => 'used-phone-checklist'];

    /** Address words used by the list, finder and compare pages. */
    public const FILTERS = ['brand', 'min', 'max', 'ram', 'storage', 'stock', 'f', 'sort', 'q', 'budget', 'need', '5g', 'a', 'b', 'c'];

    public static function register(): void
    {
        add_action('init', self::addRules(...));
        add_filter('query_vars', fn (array $vars): array => [...$vars, 'pa_page', 'pa_lang', 'pa_id']);
        add_filter('language_attributes', self::attributes(...));
        add_action('wp_head', self::links(...), 1);
        add_filter('redirect_canonical', fn ($url) => get_query_var('pa_page') ? false : $url);
        add_action('template_redirect', self::show(...));
    }

    public static function addRules(): void
    {
        foreach (['en' => '', 'ur' => 'ur/'] as $lang => $prefix) {
            add_rewrite_rule("^{$prefix}phones/([a-z0-9-]+)/?$", "index.php?pa_page=phone&pa_lang=$lang&pa_id=\$matches[1]", 'top');
            foreach (self::PAGES as $page => $slug) {
                add_rewrite_rule("^{$prefix}$slug/?$", "index.php?pa_page=$page&pa_lang=$lang", 'top');
            }
        }
    }

    public static function url(string $page, string $lang, string $id = ''): string
    {
        $path = $page === 'phone' ? "phones/$id" : self::PAGES[$page];
        return home_url(($lang === 'ur' ? '/ur/' : '/') . "$path/");
    }

    public static function attributes(string $html): string
    {
        return match (get_query_var('pa_page') ? get_query_var('pa_lang') : '') {
            'ur' => 'lang="ur-PK" dir="rtl"',
            'en' => 'lang="en-PK" dir="ltr"',
            default => $html,
        };
    }

    /** Tells Google which page is for which language. */
    public static function links(): void
    {
        $page = get_query_var('pa_page');
        if (!$page || is_404()) {
            return;
        }
        $id = get_query_var('pa_id');
        printf("<link rel=\"canonical\" href=\"%s\">\n", esc_url(self::url($page, get_query_var('pa_lang'), $id)));
        foreach (['en-PK' => 'en', 'ur-PK' => 'ur', 'x-default' => 'en'] as $code => $lang) {
            printf("<link rel=\"alternate\" hreflang=\"%s\" href=\"%s\">\n", $code, esc_url(self::url($page, $lang, $id)));
        }
        // Filtered lists are for visitors. Google should index only the plain list.
        if (array_intersect_key($_GET, array_flip(self::FILTERS))) {
            echo "<meta name=\"robots\" content=\"noindex,follow\">\n";
        }
    }

    public static function show(): void
    {
        global $wp_query;
        $page = get_query_var('pa_page');
        if (!$page) {
            return;
        }
        $phones = Store::all();
        if ($page === 'phone' && !isset($phones[get_query_var('pa_id')])) {
            $wp_query->set_404();
            status_header(404);
            return;
        }
        $wp_query->is_home = false;
        status_header(200);
        get_header();
        echo '<main class="pa">', View::render($page, get_query_var('pa_lang'), $phones), '</main>';
        get_footer();
        exit;
    }
}
```

- [ ] **Step 4: Add page titles and descriptions** with `document_title_parts` and one `<meta name="description">`, in the page's language. If Yoast SEO is active, turn off its canonical, title and description on these pages with its own filters, so nothing appears twice.
- [ ] **Step 5: Add all pages to the WordPress sitemap** with a `WP_Sitemaps_Provider` named `phones`, in both languages.
- [ ] **Step 6: Run the tests, then commit** `Add English and Urdu addresses`

### Task 5: Phone page with price comparison

**Files:** create `templates/phone.php`, `src/View.php`, `src/Words.php`, `assets/pa.css`; extend `plugin/tests/pages.js`.

**Interfaces:** consumes `Offers::visible()`, `Used::isFresh()`, `Labels::pick()`, `Scorer::scoreAll()`. Produces `Words::get(string $key, string $lang): string`, which throws on an unknown key.

- [ ] **Step 1: Write the page tests** for Galaxy A57 and Redmi 15C in both languages:
  - Order: name, labels, price table, quick facts, scores, pros, cons, common issues, user reports, buy if, don't buy if, sources.
  - One price block per size, cheapest shop first, each with shop, price, stock, date and link. The cheapest is marked "Lowest price", and the saving against the next shop is shown in rupees.
  - The A57 12/512 shows Mega.pk in stock above PriceOye out of stock.
  - When only one shop has a price, the page says "Only one shop checked" and does not say "Lowest price".
  - The Urdu page has no English sentence, and the English page has no Urdu letters except the language link.
- [ ] **Step 2: Run them and see them fail.**
- [ ] **Step 3: Build the template.** Reuse the design and wording of `pilot/build_report.py`, including the table that turns into rows on small screens. Add a note under prices: "Prices change. Check the shop before you pay."
- [ ] **Step 4: Add the link-only shops** from `Offers::linksFor()`, with no price beside them and the line "Check that the phone is PTA approved. Pay on delivery if you can." Check each address in a normal browser first. Daraz blocks robots from `/catalog/`, so if no plain search address works, link to its front page. Use the affiliate link when the owner has an account.
- [ ] **Step 5: Add schema.org data:** `Product` with one `AggregateOffer` per size, using only visible offers. No `aggregateRating`, because we have no ratings of our own.
- [ ] **Step 6: Look at screenshots** at 360 px and 900 px in both languages, run the tests, and commit `Add the phone page with shop prices`

### Task 6: Phone list with filters and search

**Files:** create `templates/list.php`; extend `View.php`, `Words.php`, `pages.js`.

**Interfaces:** consumes `Filter::apply()`. Address words: `brand[]`, `min`, `max`, `ram`, `storage`, `stock`, `f[]`, `sort` (`price`, `new`, or a name in `Scorer::NAMES`), `q`.

- [ ] **Step 1: Write the tests.**
  - Brand Samsung with maximum 100,000 shows only Samsung phones, each with a matching size and price.
  - 12GB RAM with maximum 100,000 shows none, and says which filter to loosen.
  - NFC shows a line such as "9 phones left out because we could not confirm this".
  - Bad input (`min=abc`, `sort=x`, `f[]=x`, `brand=a` where a list is expected) shows the page without that filter and never gives an error.
  - Filters stay in the address, so a filtered list can be shared on WhatsApp.
  - Search finds "redmi note 15", "sasta mobile" and "achi battery".
- [ ] **Step 2: Run them and see them fail.**
- [ ] **Step 3: Build a plain GET form** that works without JavaScript. On small screens the filters sit in a closed `<details>` with the number of active filters. Budget buttons: under 40,000; 40,000 to 60,000; 60,000 to 100,000; 100,000 to 150,000; above 150,000; or an own minimum and maximum.
- [ ] **Step 4: Search.** Match the name first. Then turn words from a fixed list into filters or sorting. First list: `sasta` (sort by price), `battery`, `camera`, `gaming`, `5g`, and their Urdu spellings.
- [ ] **Step 5: Run the tests and commit** `Add the phone list with filters`

### Task 7: Finder and compare pages

**Files:** create `templates/finder.php`, `templates/compare.php`; extend `pages.js`.

**Interfaces:** consumes `Finder::find()` with `budget`, `need`, `needs_5g`, `min_storage`, `brand`. Compare takes phone ids in `a`, `b` and optional `c`.

- [ ] **Step 1: Write the tests.** Rs 80,000 for camera never starts with the itel City 300i. The A07 never leads a group. No phone appears twice. Each result shows its size, best shop, price and confidence label. "Used" shows the checklist link. Compare with two phones shows them side by side at 900 px and still fits at 360 px. An unknown or repeated id is ignored with a clear message.
- [ ] **Step 2: Run them and see them fail.**
- [ ] **Step 3: Build both pages.** The first phone in each group is open and the others sit in `<details>`. An empty group says why it is empty.
- [ ] **Step 4: Add shortcodes** `[phone_finder lang="ur"]` and `[phone_list lang="ur"]`, so both can be placed in an Elementor page.
- [ ] **Step 5: Run the tests and commit** `Add the finder and compare pages`

### Task 8: Used phones

**Files:** create `templates/used.php`; extend `templates/phone.php`, `Store.php`, `Words.php`, `pages.js`, `plugin/tests/store.php`.

**Interfaces:** a variant may hold `used: {low, high, ads, checked}`. `Store::propose()` rejects it when `Used::errors()` is not empty, and holds any change to it.

- [ ] **Step 1: Write the tests.** A fresh range shows "Used: Rs 50,000 to 58,000, from 7 ads, checked 24 December". A 31-day-old range is hidden. Four ads are rejected. The OLX and Facebook buttons open in a new tab with `rel="nofollow noopener"`.
- [ ] **Step 2: Run them and see them fail.**
- [ ] **Step 3: Add the used box** to the phone page: range (only when the owner has switched ranges on), two buttons, and a warning that the prices come from ads and may differ from the final price.
- [ ] **Step 4: Check the two search addresses by hand** in a normal browser before using them. [ASSUMPTION] OLX: `https://www.olx.com.pk/items/q-redmi-note-15`. Facebook: `https://www.facebook.com/marketplace/search/?query=redmi%20note%2015`. If one does not work, link to the site's front page.
- [ ] **Step 5: Write the checklist page** in both languages: check the IMEI with PTA (confirm the current steps on PTA's own site first), match the IMEI on the phone and box, check the original box and bill, test the screen, cameras, charging, SIM and speaker, check that the old owner's Google, Xiaomi or Samsung account is removed, meet in a safe public place, and never pay in advance.
- [ ] **Step 6: Run the tests and commit** `Add used prices and the used phone checklist`

### Task 9: Admin: approval list, price entry and undo

**Files:** create `src/Admin.php`; extend `plugin/tests/store.php`, `pages.js`.

**Interfaces:** consumes `Store::changes()`, `approve()`, `refuse()`, `undo()`, `propose()`.

- [ ] **Step 1: Write the tests.** A visitor and an Editor cannot open the page. A request without a nonce changes nothing. Approve, refuse and undo each work once. Typing a Mega.pk price adds the offer. A Mega.pk offer with a link to another site is refused with a clear message.
- [ ] **Step 2: Run them and see them fail.**
- [ ] **Step 3: Build three screens** under "Phone Advisor":
  1. **Waiting:** each held change with old and new values side by side, the reasons, source links, Approve and Refuse. When the live phone changed after the proposal, say so and ask for a new check.
  2. **Prices:** choose a phone and size, then correct or add an offer from an allowed shop (price, stock, PTA approved, link) or a used range (lowest, highest, number of ads). Today's date is filled in.
  3. **History:** the last 50 published changes with Undo.
- [ ] **Step 4: Show the number of waiting changes** beside the menu name.
- [ ] **Step 5: Run the tests and commit** `Add the approval list and price entry`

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

Tasks 1 to 5 give a site you can open and check. Tasks 6 to 9 add filters, the finder, used phones and approvals. Tasks 10 and 11 make it ready for hosting.
