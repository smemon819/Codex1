# Phone Advisor Engine Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Build the part that scores phones, decides which updates are safe to publish, and picks the finder results.

**Architecture:** A small PHP library in `engine/` with no WordPress code in it, so every rule can be tested in under a second. The WordPress plugin (plan 2) and the AI collector (plan 3) will both use it. It reads plain arrays and returns plain arrays; it never touches a database or the internet.

**Tech Stack:** PHP 8.3, Composer, PHPUnit 11.5.

**Status:** Built on 2026-12-24. After the plan was finished, `Checker` also got value checks (bad types, impossible numbers, unknown facts, incomplete issues), and `Phone::fromModel()` plus one-size-per-phone results in `Finder` were added for phones sold in several sizes, so the code in `engine/` is newer than the code shown here.

**Spec:** `docs/superpowers/specs/2026-12-24-phone-advisor-design.md`

## Where this fits

| Plan | Builds | Needs first |
|---|---|---|
| **1. Engine (this one)** | Scores, safety rules, finder logic | Nothing |
| 2. WordPress plugin | Phone pages in both languages, finder, compare, checklist, search, approval list, undo | Plan 1, a test site |
| 3. AI collector | Weekly and monthly runs, spending limit, failure emails | Plans 1 and 2, API keys, site terms checked |
| 4. Launch | 30 phones, speed test, 10 real people | Plans 1 to 3 |

Plans 2 to 4 are written when the plan before them is finished, because each depends on what we learn.

## Global Constraints

- PHP 8.3 or newer. Every file starts with `declare(strict_types=1);`.
- No runtime packages. PHPUnit is the only development package.
- Money is a whole number of Pakistani rupees.
- Dates are `YYYY-MM-DD`.
- Every fact has a value, an `https://` source and a checked date.
- The AI never writes a score and never publishes directly.
- No secrets, personal details or copied review text in the repository.

## Fact names

| Fact | Type | Example |
|---|---|---|
| `list_price`, `shop_price` | int, PKR | `90995` |
| `stock` | `in_stock`, `out_of_stock`, `discontinued` | `in_stock` |
| `network` | `4G` or `5G` | `5G` |
| `bands_5g` | list of bands, brand site only | `["n40", "n78"]` |
| `storage_gb`, `ram_gb`, `battery_mah`, `charge_watts` | int | `256` |
| `storage_speed` | `emmc5.1`, `ufs2.2`, `ufs3.0`, `ufs3.1`, `ufs4.0` | `ufs3.1` |
| `sensor_size` | float, inches | `0.641` for 1/1.56" |
| `ois`, `ultrawide` | bool | `true` |
| `video_lines` | int | `2160` for 4K |
| `benchmark` | int, AnTuTu 10 total | `650000` |
| `camera_review` | 0 to 10, Notebookcheck camera percent divided by 10 | `7.5` |
| `wifi_hours` | float, Notebookcheck WiFi test | `14.9` |
| `max_temp_c` | float, highest surface temperature in Notebookcheck's load test | `47.8` |
| `glass` | `gorilla3`, `gorilla5`, `gorilla7i`, `victus`, `victus_plus`, `victus2` | `victus_plus` |
| `updates_until` | int, year | `2032` |
| `water_rating` | int, IP number | `67` |

A fact that was not found is left out. Never fill it with a guess.

---

### Task 1: Phone record

**Files:**
- Create: `engine/composer.json`
- Create: `engine/.gitignore`
- Create: `engine/src/Phone.php`
- Create: `engine/tests/Make.php`
- Create: `engine/tests/PhoneTest.php`

**Interfaces:**
- Consumes: nothing
- Produces: `Phone::fromArray(array $row): Phone`, `Phone->get(string $fact): mixed`, `Phone->hasActiveIssue(): bool`, `Phone->hasFreshPrice(DateTimeImmutable $today): bool`, public `id`, `name`, `brand`, `variant`, `facts`, `issues`. Test helpers `Make::phone(...)` and `Make::issue(...)`.

- [x] **Step 1: Set up the package**

`engine/composer.json`:

```json
{
    "name": "phone-advisor/engine",
    "description": "Scores, safety rules and finder for the Pakistan phone advisor",
    "type": "library",
    "license": "proprietary",
    "require": { "php": ">=8.3" },
    "require-dev": { "phpunit/phpunit": "^11.5" },
    "autoload": { "psr-4": { "PhoneAdvisor\\": "src/" } },
    "autoload-dev": { "psr-4": { "PhoneAdvisor\\Tests\\": "tests/" } }
}
```

`engine/.gitignore`:

```text
vendor/
.phpunit.result.cache
```

`engine/tests/Make.php`, a helper used by every later test:

```php
<?php
declare(strict_types=1);

namespace PhoneAdvisor\Tests;

use PhoneAdvisor\Phone;

/** Builds valid phones for tests. Pass only the facts the test cares about. */
final class Make
{
    /** @param array<string, mixed> $facts */
    public static function phone(string $id, array $facts = [], array $issues = [], string $checked = '2026-12-24', string $variant = '8GB + 256GB', string $brand = 'Samsung'): Phone
    {
        $facts += ['list_price' => 100000, 'shop_price' => 95000, 'stock' => 'in_stock', 'network' => '4G', 'storage_gb' => 256];
        $rows = [];
        foreach ($facts as $name => $value) {
            $rows[$name] = ['value' => $value, 'source' => 'https://www.samsung.com/pk/x', 'checked' => $checked];
        }
        return Phone::fromArray(['id' => $id, 'name' => $id, 'brand' => $brand, 'variant' => $variant, 'facts' => $rows, 'issues' => $issues]);
    }

    public static function issue(string $status = 'active', int $owners = 26, array $sources = ['https://www.samsung.com/pk/x', 'https://www.androidauthority.com/y']): array
    {
        return ['key' => 'touch-freeze', 'status' => $status, 'owners' => $owners, 'sources' => $sources];
    }
}
```

Run: `cd engine && composer install`
Expected: PHPUnit 11.5 is installed and `composer.lock` is created. Commit the lock file.

- [x] **Step 2: Write the failing test** in `engine/tests/PhoneTest.php`

```php
<?php
declare(strict_types=1);

namespace PhoneAdvisor\Tests;

use PhoneAdvisor\Phone;
use PHPUnit\Framework\TestCase;

final class PhoneTest extends TestCase
{
    public function testReadsFactsAndReturnsNullWhenMissing(): void
    {
        $phone = Make::phone('a', ['ram_gb' => 8]);
        self::assertSame(8, $phone->get('ram_gb'));
        self::assertNull($phone->get('benchmark'));
    }

    public function testRejectsRecordWithoutName(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('name');
        Phone::fromArray(['id' => 'a', 'brand' => 'b', 'variant' => 'c', 'facts' => ['x' => []]]);
    }

    public function testPriceIsFreshForFourteenDays(): void
    {
        $phone = Make::phone('a', checked: '2026-12-01');
        self::assertTrue($phone->hasFreshPrice(new \DateTimeImmutable('2026-12-15')));
        self::assertFalse($phone->hasFreshPrice(new \DateTimeImmutable('2026-12-16')));
        self::assertFalse($phone->hasFreshPrice(new \DateTimeImmutable('2026-11-30')));
    }

    public function testFixedIssueIsNotActive(): void
    {
        self::assertTrue(Make::phone('a', issues: [Make::issue()])->hasActiveIssue());
        self::assertFalse(Make::phone('a', issues: [Make::issue('fixed')])->hasActiveIssue());
    }
}
```

- [x] **Step 3: Check that it fails**

Run: `cd engine && vendor/bin/phpunit tests/PhoneTest.php`
Expected: FAIL with `Class "PhoneAdvisor\Phone" not found`

- [x] **Step 4: Write the code**

`engine/src/Phone.php`:

```php
<?php
declare(strict_types=1);

namespace PhoneAdvisor;

/** One phone in one exact variant. Every fact carries its own source and date. */
final class Phone
{
    public const STOCK = ['in_stock', 'out_of_stock', 'discontinued'];

    /**
     * @param array<string, array{value: mixed, source: string, checked: string}> $facts
     * @param list<array{key: string, status: string, owners: int, sources: list<string>}> $issues
     */
    public function __construct(
        public readonly string $id,
        public readonly string $name,
        public readonly string $brand,
        public readonly string $variant,
        public readonly array $facts,
        public readonly array $issues = [],
    ) {
    }

    /** @param array<string, mixed> $row */
    public static function fromArray(array $row): self
    {
        foreach (['id', 'name', 'brand', 'variant', 'facts'] as $key) {
            if (empty($row[$key])) {
                throw new \InvalidArgumentException("Phone record is missing: $key");
            }
        }
        return new self($row['id'], $row['name'], $row['brand'], $row['variant'], $row['facts'], $row['issues'] ?? []);
    }

    public function get(string $fact): mixed
    {
        return $this->facts[$fact]['value'] ?? null;
    }

    /** An issue counts until it is marked fixed. */
    public function hasActiveIssue(): bool
    {
        foreach ($this->issues as $issue) {
            if ($issue['status'] !== 'fixed') {
                return true;
            }
        }
        return false;
    }

    /** Prices older than 14 days are hidden. */
    public function hasFreshPrice(\DateTimeImmutable $today): bool
    {
        $checked = $this->facts['shop_price']['checked'] ?? null;
        if ($checked === null || $this->get('shop_price') === null) {
            return false;
        }
        $age = (new \DateTimeImmutable($checked))->diff($today);
        return !$age->invert && $age->days <= 14;
    }
}
```

- [x] **Step 5: Check that it passes**

Run: `cd engine && vendor/bin/phpunit tests/PhoneTest.php`
Expected: `OK (4 tests, 9 assertions)`

- [x] **Step 6: Commit**

```bash
git add engine && git commit -m "Add phone record"
```

### Task 2: Scorer

**Files:**
- Create: `engine/src/Scorer.php`
- Create: `engine/tests/ScorerTest.php`

**Interfaces:**
- Consumes: `Phone->get()`, `Phone->hasActiveIssue()`
- Produces: `Scorer::scoreAll(list<Phone> $phones, int $year): array` returning, by phone id, the eight scores in `Scorer::NAMES` (0 to 10) and `confidence` (`high`, `medium`, `low`)

- [x] **Step 1: Write the failing test** in `engine/tests/ScorerTest.php`

```php
<?php
declare(strict_types=1);

namespace PhoneAdvisor\Tests;

use PhoneAdvisor\Scorer;
use PHPUnit\Framework\TestCase;

final class ScorerTest extends TestCase
{
    private static function score(array ...$phones): array
    {
        $made = [];
        foreach ($phones as $i => $facts) {
            $made[] = Make::phone("p$i", $facts);
        }
        return array_values(Scorer::scoreAll($made, 2026));
    }

    public function testFixedScaleWithLimits(): void
    {
        $full = fn (int $mah, int $watts, int $hours) => ['battery_mah' => $mah, 'charge_watts' => $watts, 'wifi_hours' => $hours];
        $s = self::score($full(4000, 10, 8), $full(5750, 50, 15), $full(9999, 120, 30));
        self::assertSame([0.0, 5.0, 10.0], array_column($s, 'battery'));
    }

    public function testAddingAPhoneDoesNotMoveOtherScores(): void
    {
        $facts = ['battery_mah' => 5000, 'updates_until' => 2031];
        [$alone] = self::score($facts);
        [$together] = self::score($facts, ['battery_mah' => 7500, 'updates_until' => 2032]);
        self::assertSame([$alone['battery'], $alone['longevity']], [$together['battery'], $together['longevity']]);
    }

    public function testUnknownInputCountsAsAverage(): void
    {
        [$unknown, $known] = self::score(['water_rating' => 68], ['water_rating' => 68, 'glass' => 'victus2']);
        self::assertSame([7.5, 10.0], [$unknown['durability'], $known['durability']]);
        self::assertSame('low', $unknown['confidence']);
    }

    public function testCompleteRecordHasHighConfidence(): void
    {
        [$s] = self::score(['sensor_size' => 0.6, 'ois' => true, 'ultrawide' => true, 'video_lines' => 2160, 'camera_review' => 8, 'benchmark' => 900000, 'ram_gb' => 8, 'storage_speed' => 'ufs3.1', 'battery_mah' => 5000, 'charge_watts' => 45, 'wifi_hours' => 15, 'max_temp_c' => 41, 'glass' => 'victus', 'updates_until' => 2032, 'water_rating' => 68]);
        self::assertSame('high', $s['confidence']);
    }

    public function testActiveIssueCostsThreeLongevityPoints(): void
    {
        $facts = ['updates_until' => 2032];
        $s = Scorer::scoreAll([Make::phone('ok', $facts), Make::phone('bad', $facts, [Make::issue()]), Make::phone('fixed', $facts, [Make::issue('fixed')])], 2026);
        self::assertSame([10.0, 7.0, 10.0], array_column($s, 'longevity'));
    }

    public function testFiveGNeedsConfirmedBands(): void
    {
        $s = self::score([], ['network' => '5G'], ['network' => '5G', 'bands_5g' => ['n78', 'n41', 'n1']], ['network' => '5G', 'bands_5g' => ['n78', 'n41', 'n40', 'n28']]);
        self::assertSame([0.0, 5.0, 8.0, 10.0], array_column($s, 'fiveg'));
    }

    public function testSamePhoneAtLowerPriceIsBetterValue(): void
    {
        self::assertSame([10.0, 0.0], array_column(self::score(['shop_price' => 50000], ['shop_price' => 100000]), 'value'));
    }

    public function testDiscontinuedPhoneDoesNotSetTheValueScale(): void
    {
        $s = self::score(['shop_price' => 50000], ['shop_price' => 100000], ['shop_price' => 1000, 'stock' => 'discontinued']);
        self::assertSame([10.0, 0.0, 10.0], array_column($s, 'value'));
    }

    public function testCoolerPhoneAndStrongerGlassScoreHigher(): void
    {
        $s = self::score(['max_temp_c' => 48.0, 'glass' => 'gorilla3', 'water_rating' => 54], ['max_temp_c' => 42.0, 'glass' => 'gorilla7i', 'water_rating' => 54], ['max_temp_c' => 36.0, 'glass' => 'victus2', 'water_rating' => 54]);
        self::assertSame([0.0, 5.0, 10.0], array_column($s, 'heat'));
        self::assertGreaterThan($s[0]['durability'], $s[1]['durability']);
        self::assertGreaterThan($s[1]['durability'], $s[2]['durability']);
    }

    public function testNoPhones(): void
    {
        self::assertSame([], Scorer::scoreAll([], 2026));
    }
}
```

- [x] **Step 2: Check that it fails**

Run: `cd engine && vendor/bin/phpunit tests/ScorerTest.php`
Expected: FAIL with `Class "PhoneAdvisor\Scorer" not found`

- [x] **Step 3: Write the code**

`engine/src/Scorer.php`:

```php
<?php
declare(strict_types=1);

namespace PhoneAdvisor;

/** Works out 0 to 10 scores on fixed scales, so adding one phone does not move the others. Only value compares phones. */
final class Scorer
{
    public const NAMES = ['camera', 'performance', 'battery', 'heat', 'durability', 'longevity', 'fiveg', 'value'];

    /** Input => [worth 0 points, worth 10 points]. */
    private const SCALES = [
        'camera' => ['sensor_size' => [0.30, 0.77], 'ois' => [0, 1], 'ultrawide' => [0, 1], 'video_lines' => [720, 2160], 'camera_review' => [0, 10]],
        'performance' => ['benchmark' => [200000, 1500000], 'ram_gb' => [2, 12], 'storage_speed' => [0, 4]],
        'battery' => ['battery_mah' => [4000, 7500], 'charge_watts' => [10, 90], 'wifi_hours' => [8, 22]],
        'heat' => ['max_temp_c' => [48, 36]],
        'durability' => ['glass' => [0, 6], 'water_rating' => [50, 68]],
        'longevity' => ['update_years_left' => [0, 6]],
    ];
    private const STORAGE = ['emmc5.1' => 0, 'ufs2.2' => 1, 'ufs3.0' => 2, 'ufs3.1' => 3, 'ufs4.0' => 4];
    private const GLASS = ['gorilla3' => 1, 'gorilla5' => 2, 'gorilla7i' => 3, 'victus' => 4, 'victus_plus' => 5, 'victus2' => 6];
    private const BANDS = ['n78' => 4, 'n41' => 4, 'n40' => 1, 'n28' => 1];
    private const NEUTRAL = 5.0;
    private const ISSUE_PENALTY = 3.0;

    /**
     * @param list<Phone> $phones
     * @return array<string, array<string, float|string>> scores by phone id, plus 'confidence'
     */
    public static function scoreAll(array $phones, int $year): array
    {
        $scores = [];
        $worth = $range = [];
        foreach ($phones as $phone) {
            $row = [];
            $seen = $total = 0;
            foreach (self::SCALES as $score => $scales) {
                $sum = 0.0;
                foreach ($scales as $input => [$zero, $ten]) {
                    $total++;
                    $value = self::number($phone, $input, $year);
                    $seen += $value === null ? 0 : 1;
                    // An unknown input counts as average, so a gap can neither win nor lose.
                    $sum += $value === null ? self::NEUTRAL : max(0.0, min(10.0, ($value - $zero) / ($ten - $zero) * 10));
                }
                $row[$score] = $sum / count($scales);
            }
            if ($phone->hasActiveIssue()) {
                $row['longevity'] = max(0.0, $row['longevity'] - self::ISSUE_PENALTY);
            }

            $total++;
            $seen += $phone->get('network') === '4G' || $phone->get('bands_5g') !== null ? 1 : 0;
            $row['fiveg'] = self::fiveG($phone);

            $price = $phone->get('shop_price');
            $worth[$phone->id] = $price ? array_sum($row) / $price : null;
            if ($price && $phone->get('stock') === 'in_stock') {
                $range[] = $worth[$phone->id];
            }
            $share = $seen / $total;
            $row['confidence'] = $share >= 0.8 ? 'high' : ($share >= 0.5 ? 'medium' : 'low');
            $scores[$phone->id] = $row;
        }

        // Only phones people can buy set the value scale.
        foreach ($scores as $id => &$row) {
            $flat = $worth[$id] === null || !$range || max($range) <= min($range);
            $row['value'] = $flat ? self::NEUTRAL : max(0.0, min(10.0, ($worth[$id] - min($range)) / (max($range) - min($range)) * 10));
            foreach (self::NAMES as $name) {
                $row[$name] = round($row[$name], 1);
            }
        }
        return $scores;
    }

    private static function number(Phone $phone, string $input, int $year): ?float
    {
        if ($input === 'update_years_left') {
            $until = $phone->get('updates_until');
            return $until === null ? null : (float) ($until - $year);
        }
        $value = $phone->get($input);
        if ($value === null) {
            return null;
        }
        if ($input === 'storage_speed') {
            return isset(self::STORAGE[$value]) ? (float) self::STORAGE[$value] : null;
        }
        if ($input === 'glass') {
            return isset(self::GLASS[$value]) ? (float) self::GLASS[$value] : null;
        }
        return (float) $value;
    }

    private static function fiveG(Phone $phone): float
    {
        if ($phone->get('network') === '4G') {
            return 0.0;
        }
        $bands = $phone->get('bands_5g');
        if ($bands === null) {
            return self::NEUTRAL;
        }
        return (float) array_sum(array_intersect_key(self::BANDS, array_flip($bands)));
    }
}
```

- [x] **Step 4: Check that it passes**

Run: `cd engine && vendor/bin/phpunit tests/ScorerTest.php`
Expected: `OK (10 tests, 13 assertions)`

- [x] **Step 5: Commit**

```bash
git add engine && git commit -m "Add scorer"
```

### Task 3: Checker

**Files:**
- Create: `engine/src/Checker.php`
- Create: `engine/tests/CheckerTest.php`

**Interfaces:**
- Consumes: `Phone`
- Produces: `Checker::check(?Phone $old, Phone $new): array` returning `decision` (`publish`, `hold`, `reject`) and `reasons` (list of plain sentences for the approval list)

- [x] **Step 1: Write the failing test** in `engine/tests/CheckerTest.php`

```php
<?php
declare(strict_types=1);

namespace PhoneAdvisor\Tests;

use PhoneAdvisor\Checker;
use PhoneAdvisor\Phone;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class CheckerTest extends TestCase
{
    public function testUnchangedPhoneIsPublished(): void
    {
        self::assertSame(['decision' => 'publish', 'reasons' => []], Checker::check(Make::phone('a'), Make::phone('a')));
    }

    public function testNewPhoneIsHeld(): void
    {
        self::assertSame(['decision' => 'hold', 'reasons' => ['new phone']], Checker::check(null, Make::phone('a')));
    }

    #[DataProvider('priceMoves')]
    public function testPriceMoves(int $before, int $after, string $decision): void
    {
        $result = Checker::check(Make::phone('a', ['shop_price' => $before]), Make::phone('a', ['shop_price' => $after]));
        self::assertSame($decision, $result['decision']);
    }

    public static function priceMoves(): array
    {
        return ['9.9% up' => [90000, 98910, 'publish'], '10% up' => [90000, 99000, 'hold'], '10% down' => [100000, 90000, 'hold']];
    }

    public function testGapIsHeldOnlyAboveTwentyFivePercent(): void
    {
        $at = Make::phone('a', ['shop_price' => 75000]);
        $over = Make::phone('a', ['shop_price' => 74999]);
        self::assertSame('publish', Checker::check($at, $at)['decision']);
        self::assertSame(['list and shop price differ by more than 25%'], Checker::check($over, $over)['reasons']);
    }

    public function testVariantChangeIsHeld(): void
    {
        self::assertSame(['variant changed'], Checker::check(Make::phone('a'), Make::phone('a', variant: '4GB + 64GB'))['reasons']);
    }

    public function testPriceFromAnotherShopIsHeld(): void
    {
        $facts = Make::phone('a')->facts;
        $facts['shop_price']['source'] = 'https://priceoye.pk/a';
        $new = new Phone('a', 'a', 'Samsung', '8GB + 256GB', $facts);
        self::assertSame(['shop_price comes from a different source'], Checker::check(Make::phone('a'), $new)['reasons']);
    }

    public function testEveryIssueChangeIsHeld(): void
    {
        $none = Make::phone('a');
        $active = Make::phone('a', issues: [Make::issue()]);
        $fixed = Make::phone('a', issues: [Make::issue('fixed')]);
        self::assertSame(['new common issue: touch-freeze'], Checker::check($none, $active)['reasons']);
        self::assertSame(['issue status changed: touch-freeze'], Checker::check($active, $fixed)['reasons']);
        self::assertSame(['common issue removed: touch-freeze'], Checker::check($active, $none)['reasons']);
        self::assertSame('publish', Checker::check($active, $active)['decision']);
    }

    public function testWeakIssueIsRejected(): void
    {
        $few = Make::phone('a', issues: [Make::issue(owners: 4)]);
        $oneSite = Make::phone('a', issues: [Make::issue(sources: ['https://www.samsung.com/1', 'https://www.samsung.com/2'])]);
        self::assertSame('reject', Checker::check($few, $few)['decision']);
        self::assertSame('reject', Checker::check($oneSite, $oneSite)['decision']);
    }

    public function testMissingSourceDateOrPriceIsRejected(): void
    {
        $facts = Make::phone('a')->facts;
        $facts['stock']['source'] = '';
        $facts['network']['checked'] = '2026-02-30';
        $facts['list_price']['value'] = 0;
        $result = Checker::check(null, new Phone('a', 'a', 'b', 'c', $facts));
        self::assertSame('reject', $result['decision']);
        self::assertEqualsCanonicalizing(['stock has no source link', 'network has no valid date', 'list_price is not a valid price'], $result['reasons']);
    }

    public function testChangedOrRemovedSpecIsHeldButStockIsNot(): void
    {
        $old = Make::phone('a', ['network' => '4G', 'ram_gb' => 8]);
        self::assertSame(['network changed'], Checker::check($old, Make::phone('a', ['network' => '5G', 'ram_gb' => 8]))['reasons']);
        self::assertSame(['ram_gb was removed'], Checker::check($old, Make::phone('a'))['reasons']);
        self::assertSame('publish', Checker::check($old, Make::phone('a', ['ram_gb' => 8, 'stock' => 'discontinued']))['decision']);
        self::assertSame('publish', Checker::check(Make::phone('a'), $old)['decision']);
    }

    public function testUnknownIssueStatusIsRejected(): void
    {
        $odd = Make::phone('a', issues: [Make::issue('solved')]);
        self::assertSame(['issue touch-freeze has an unknown status'], Checker::check($odd, $odd)['reasons']);
    }

    public function testLabResultsMustComeFromOneTester(): void
    {
        $facts = Make::phone('a', ['wifi_hours' => 14.9])->facts;
        $other = new Phone('a', 'a', 'b', 'c', $facts);
        self::assertSame(['wifi_hours must come from notebookcheck.net'], Checker::check($other, $other)['reasons']);
        $facts['wifi_hours']['source'] = 'https://www.notebookcheck.net/a';
        $lab = new Phone('a', 'a', 'b', 'c', $facts);
        self::assertSame('publish', Checker::check($lab, $lab)['decision']);
    }

    public function testBandsMustComeFromBrandSite(): void
    {
        $good = Make::phone('a', ['network' => '5G', 'bands_5g' => ['n78']]);
        self::assertSame('publish', Checker::check($good, $good)['decision']);
        foreach (['https://priceoye.pk/a', 'https://fakesamsung.com/a'] as $url) {
            $facts = $good->facts;
            $facts['bands_5g']['source'] = $url;
            $bad = new Phone('a', 'a', 'b', 'c', $facts);
            self::assertSame(['5G bands must come from the brand site'], Checker::check($bad, $bad)['reasons']);
        }
    }
}
```

- [x] **Step 2: Check that it fails**

Run: `cd engine && vendor/bin/phpunit tests/CheckerTest.php`
Expected: FAIL with `Class "PhoneAdvisor\Checker" not found`

- [x] **Step 3: Write the code**

`engine/src/Checker.php`:

```php
<?php
declare(strict_types=1);

namespace PhoneAdvisor;

/** Decides whether a proposed record is published, held for a person, or rejected. */
final class Checker
{
    public const BRAND_SITES = ['samsung.com', 'vivo.com', 'mi.com', 'infinixmobility.com', 'tecno-mobile.com', 'tecno.com'];

    /** Lab results are only comparable when one tester made them all. */
    public const LAB_SITE = 'notebookcheck.net';
    public const LAB_FACTS = ['wifi_hours', 'max_temp_c', 'camera_review'];

    /** @return array{decision: 'publish'|'hold'|'reject', reasons: list<string>} */
    public static function check(?Phone $old, Phone $new): array
    {
        $errors = self::errors($new);
        if ($errors) {
            return ['decision' => 'reject', 'reasons' => $errors];
        }
        $holds = self::holds($old, $new);
        return ['decision' => $holds ? 'hold' : 'publish', 'reasons' => $holds];
    }

    /** @return list<string> */
    private static function errors(Phone $phone): array
    {
        $errors = [];
        foreach ($phone->facts as $name => $fact) {
            if (!preg_match('#^https://#', $fact['source'] ?? '')) {
                $errors[] = "$name has no source link";
            }
            $date = $fact['checked'] ?? '';
            if (!preg_match('/^(\d{4})-(\d\d)-(\d\d)$/', $date, $d) || !checkdate((int) $d[2], (int) $d[3], (int) $d[1])) {
                $errors[] = "$name has no valid date";
            }
        }
        foreach (['list_price', 'shop_price'] as $name) {
            $price = $phone->get($name);
            if (!is_int($price) || $price <= 0) {
                $errors[] = "$name is not a valid price";
            }
        }
        if (!in_array($phone->get('stock'), Phone::STOCK, true)) {
            $errors[] = 'stock is not a known value';
        }
        if (!in_array($phone->get('network'), ['4G', '5G'], true)) {
            $errors[] = 'network is not a known value';
        }
        if ($phone->get('bands_5g') !== null && !self::isOn($phone->facts['bands_5g']['source'] ?? '', self::BRAND_SITES)) {
            $errors[] = '5G bands must come from the brand site';
        }
        foreach (self::LAB_FACTS as $name) {
            if ($phone->get($name) !== null && !self::isOn($phone->facts[$name]['source'] ?? '', [self::LAB_SITE])) {
                $errors[] = "$name must come from " . self::LAB_SITE;
            }
        }
        foreach ($phone->issues as $issue) {
            if (!in_array($issue['status'], ['active', 'fixed'], true)) {
                $errors[] = "issue {$issue['key']} has an unknown status";
            }
            $hosts = array_unique(array_map(fn ($s) => parse_url($s, PHP_URL_HOST), $issue['sources']));
            if ($issue['owners'] < 5 || count($hosts) < 2) {
                $errors[] = "issue {$issue['key']} needs 5 owners and 2 sources";
            }
        }
        return $errors;
    }

    /** @return list<string> */
    private static function holds(?Phone $old, Phone $new): array
    {
        $holds = [];
        if ($old === null) {
            $holds[] = 'new phone';
        } elseif ($old->variant !== $new->variant) {
            $holds[] = 'variant changed';
        } else {
            foreach (['list_price', 'shop_price'] as $name) {
                $before = $old->get($name);
                $sameSource = self::host($old->facts[$name]['source']) === self::host($new->facts[$name]['source']);
                if (!$sameSource) {
                    $holds[] = "$name comes from a different source";
                } elseif (abs($new->get($name) - $before) * 10 >= $before) {
                    $holds[] = "$name changed by 10% or more";
                }
            }
            // Hardware does not change after launch, so an edited spec means one of the two values is wrong.
            foreach (array_diff(array_keys($old->facts), ['list_price', 'shop_price', 'stock']) as $name) {
                if ($new->get($name) === null) {
                    $holds[] = "$name was removed";
                } elseif ($new->get($name) !== $old->get($name)) {
                    $holds[] = "$name changed";
                }
            }
        }
        $list = $new->get('list_price');
        if (abs($list - $new->get('shop_price')) * 4 > $list) {
            $holds[] = 'list and shop price differ by more than 25%';
        }
        $before = array_column($old->issues ?? [], 'status', 'key');
        $after = array_column($new->issues, 'status', 'key');
        foreach ($after as $key => $status) {
            if (!isset($before[$key])) {
                $holds[] = "new common issue: $key";
            } elseif ($before[$key] !== $status) {
                $holds[] = "issue status changed: $key";
            }
        }
        foreach (array_diff_key($before, $after) as $key => $status) {
            $holds[] = "common issue removed: $key";
        }
        return $holds;
    }

    private static function host(string $url): string
    {
        return strtolower((string) parse_url($url, PHP_URL_HOST));
    }

    /** @param list<string> $sites */
    private static function isOn(string $url, array $sites): bool
    {
        foreach ($sites as $site) {
            if (self::host($url) === $site || str_ends_with(self::host($url), ".$site")) {
                return true;
            }
        }
        return false;
    }
}
```

- [x] **Step 4: Check that it passes**

Run: `cd engine && vendor/bin/phpunit tests/CheckerTest.php`
Expected: `OK (15 tests, 27 assertions)`

- [x] **Step 5: Commit**

```bash
git add engine && git commit -m "Add publishing checks"
```

### Task 4: Finder

**Files:**
- Create: `engine/src/Finder.php`
- Create: `engine/tests/FinderTest.php`

**Interfaces:**
- Consumes: `Phone`, `Scorer::scoreAll()`
- Produces: `Finder::find(list<Phone> $phones, array $wants, DateTimeImmutable $today): array` returning phone ids under `best`, `cheaper`, `longest`; `Finder::match(array $scores, string $need): float`. Needs: `camera`, `gaming`, `battery`, `long_life`, `parents`, `student_work`.

- [x] **Step 1: Write the failing test** in `engine/tests/FinderTest.php`

```php
<?php
declare(strict_types=1);

namespace PhoneAdvisor\Tests;

use PhoneAdvisor\Finder;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class FinderTest extends TestCase
{
    private static function find(array $phones, array $wants = []): array
    {
        return Finder::find($phones, $wants + ['budget' => 200000, 'need' => 'battery'], new \DateTimeImmutable('2026-12-24'));
    }

    public function testNothingFits(): void
    {
        self::assertSame(['best' => [], 'cheaper' => [], 'longest' => []], self::find([Make::phone('a')], ['budget' => 1000]));
    }

    public function testOnePhoneFillsOnlyBestMatch(): void
    {
        self::assertSame(['best' => ['a'], 'cheaper' => [], 'longest' => []], self::find([Make::phone('a')]));
    }

    public function testThreePerGroupAndNoRepeats(): void
    {
        $phones = [];
        for ($i = 0; $i < 12; $i++) {
            $phones[] = Make::phone("p$i", ['updates_until' => 2031, 'wifi_hours' => 22 - $i, 'charge_watts' => 90 - $i * 7, 'shop_price' => 150000 - $i * 10000]);
        }
        $result = self::find($phones);
        self::assertSame([3, 3, 3], array_map(count(...), array_values($result)));
        self::assertCount(9, array_unique(array_merge(...array_values($result))));
    }

    public function testCheaperMeansFifteenPercentLess(): void
    {
        $strong = fn (string $id, int $price, int $hours) => Make::phone($id, ['shop_price' => $price, 'list_price' => $price, 'wifi_hours' => $hours, 'updates_until' => 2031]);
        $result = self::find([$strong('top', 100000, 22), $strong('b', 100000, 20), $strong('c', 100000, 18), $strong('at', 85000, 8), $strong('over', 85001, 8)]);
        self::assertSame(['top', 'b', 'c'], $result['best']);
        self::assertSame(['at'], $result['cheaper']);
        self::assertSame(['over'], $result['longest']);
    }

    #[DataProvider('hidden')]
    public function testHiddenPhones(array $facts, string $checked, array $wants): void
    {
        self::assertSame([], self::find([Make::phone('a', $facts, checked: $checked)], $wants)['best']);
    }

    public static function hidden(): array
    {
        return [
            'discontinued' => [['stock' => 'discontinued'], '2026-12-24', []],
            'out of stock' => [['stock' => 'out_of_stock'], '2026-12-24', []],
            'old price' => [[], '2026-12-09', []],
            '4G when 5G is needed' => [[], '2026-12-24', ['needs_5g' => true]],
            'too little storage' => [['storage_gb' => 64], '2026-12-24', ['min_storage' => 128]],
            'other brand' => [[], '2026-12-24', ['brand' => 'vivo']],
        ];
    }

    public function testPhoneWithIssueNeverLeads(): void
    {
        $bad = Make::phone('bad', ['battery_mah' => 9000], [Make::issue()]);
        self::assertSame(['good', 'bad'], self::find([$bad, Make::phone('good', ['battery_mah' => 5000])])['best']);
        self::assertSame([], self::find([$bad])['best']);
    }

    public function testLongestLastingNeedsConfirmedUpdates(): void
    {
        $phones = array_map(fn ($i) => Make::phone("top$i", ['battery_mah' => 7000]), range(1, 3));
        $phones[] = Make::phone('unknown', ['water_rating' => 68]);
        $phones[] = Make::phone('known', ['updates_until' => 2029]);
        self::assertSame(['known'], self::find($phones)['longest']);
    }

    public function testNeedWeights(): void
    {
        $scores = ['camera' => 10.0, 'performance' => 0.0, 'battery' => 10.0, 'heat' => 7.0, 'durability' => 0.0, 'longevity' => 10.0, 'fiveg' => 8.0, 'value' => 0.0];
        self::assertSame(7.5, Finder::match($scores, 'camera'));
        self::assertSame(7.08, Finder::match($scores, 'parents'));
        self::assertSame(3.21, Finder::match($scores, 'student_work'));
    }

    public function testUnknownNeed(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        self::find([], ['need' => 'flying']);
    }
}
```

- [x] **Step 2: Check that it fails**

Run: `cd engine && vendor/bin/phpunit tests/FinderTest.php`
Expected: FAIL with `Class "PhoneAdvisor\Finder" not found`

- [x] **Step 3: Write the code**

`engine/src/Finder.php`:

```php
<?php
declare(strict_types=1);

namespace PhoneAdvisor;

/** Picks up to 3 phones for each of the 3 result groups. */
final class Finder
{
    private const SIZE = 3;
    private const MAIN = [
        'camera' => ['camera'],
        'gaming' => ['performance'],
        'battery' => ['battery'],
        'long_life' => ['longevity'],
        'parents' => ['battery', 'longevity'],
        'student_work' => ['value'],
    ];

    /**
     * @param list<Phone> $phones
     * @param array{budget: int, need: string, needs_5g?: bool, min_storage?: int, brand?: string} $wants
     * @return array{best: list<string>, cheaper: list<string>, longest: list<string>} phone ids
     */
    public static function find(array $phones, array $wants, \DateTimeImmutable $today): array
    {
        if (!isset(self::MAIN[$wants['need']])) {
            throw new \InvalidArgumentException("Unknown need: {$wants['need']}");
        }
        $scores = Scorer::scoreAll($phones, (int) $today->format('Y'));
        $match = $long = $fit = [];
        foreach ($phones as $phone) {
            if (self::fits($phone, $wants, $today)) {
                $fit[$phone->id] = $phone;
                $match[$phone->id] = self::match($scores[$phone->id], $wants['need']);
                $long[$phone->id] = ($scores[$phone->id]['longevity'] + $scores[$phone->id]['durability']) / 2;
            }
        }

        $best = self::pick($fit, $match);
        $left = array_diff_key($fit, array_flip($best));
        $cheaper = [];
        if ($best) {
            $limit = $fit[$best[0]]->get('shop_price') * 0.85;
            $cheaper = self::pick(array_filter($left, fn (Phone $p) => $p->get('shop_price') <= $limit), $match);
        }
        $left = array_diff_key($left, array_flip($cheaper));
        // Never call a phone long lasting when nobody has confirmed its updates.
        $left = array_filter($left, fn (Phone $p) => $p->get('updates_until') !== null);
        return ['best' => $best, 'cheaper' => $cheaper, 'longest' => self::pick($left, $long)];
    }

    /** @param array<string, float|string> $scores */
    public static function match(array $scores, string $need): float
    {
        $main = self::MAIN[$need];
        $others = array_diff(Scorer::NAMES, $main);
        $sum = 0.0;
        foreach (Scorer::NAMES as $name) {
            $sum += $scores[$name] * (in_array($name, $main, true) ? 0.5 / count($main) : 0.5 / count($others));
        }
        return round($sum, 2);
    }

    /** @param array<string, mixed> $wants */
    private static function fits(Phone $phone, array $wants, \DateTimeImmutable $today): bool
    {
        return $phone->get('stock') === 'in_stock'
            && $phone->hasFreshPrice($today)
            && $phone->get('shop_price') <= $wants['budget']
            && (empty($wants['needs_5g']) || $phone->get('network') === '5G')
            && ($phone->get('storage_gb') ?? 0) >= ($wants['min_storage'] ?? 0)
            && (empty($wants['brand']) || strcasecmp($phone->brand, $wants['brand']) === 0);
    }

    /**
     * Highest rank first; the cheaper phone wins a tie. A phone with an active issue never leads a group.
     *
     * @param array<string, Phone> $phones
     * @param array<string, float> $rank
     * @return list<string>
     */
    private static function pick(array $phones, array $rank): array
    {
        uasort($phones, fn (Phone $a, Phone $b) => [$rank[$b->id], $a->get('shop_price'), $a->id] <=> [$rank[$a->id], $b->get('shop_price'), $b->id]);
        foreach ($phones as $id => $phone) {
            if (!$phone->hasActiveIssue()) {
                return array_slice(array_values(array_unique([$id, ...array_keys($phones)])), 0, self::SIZE);
            }
        }
        return [];
    }
}
```

- [x] **Step 4: Check that it passes**

Run: `cd engine && vendor/bin/phpunit tests/FinderTest.php`
Expected: `OK (14 tests, 20 assertions)`

- [x] **Step 5: Commit**

```bash
git add engine && git commit -m "Add finder"
```

### Task 5: Run it on the 10 real phones

**Files:**
- Create: `engine/bin/import-pilot.php`
- Create: `engine/bin/find.php`
- Create: `engine/data/phones.json`
- Create: `engine/tests/PilotTest.php`

**Interfaces:**
- Consumes: everything above, and `pilot/phones.json`
- Produces: `engine/data/phones.json`, the first 10 records in the final format, and a command to try the finder

- [x] **Step 1: Write the failing test** in `engine/tests/PilotTest.php`

```php
<?php
declare(strict_types=1);

namespace PhoneAdvisor\Tests;

use PhoneAdvisor\Checker;
use PhoneAdvisor\Finder;
use PhoneAdvisor\Phone;
use PhoneAdvisor\Scorer;
use PHPUnit\Framework\TestCase;

/** Runs the engine on the 10 phones the owner checked by hand. */
final class PilotTest extends TestCase
{
    /** @return list<Phone> */
    private static function phones(): array
    {
        $rows = json_decode(file_get_contents(__DIR__ . '/../data/phones.json'), true, flags: JSON_THROW_ON_ERROR);
        return array_map(Phone::fromArray(...), $rows);
    }

    public function testNoPilotRecordIsRejected(): void
    {
        self::assertCount(10, self::phones());
        foreach (self::phones() as $phone) {
            self::assertSame('hold', Checker::check(null, $phone)['decision'], $phone->id);
        }
    }

    public function testOnlyTheInfinixGapIsHeldOnASecondRun(): void
    {
        $held = array_filter(self::phones(), fn (Phone $p) => Checker::check($p, $p)['decision'] === 'hold');
        self::assertSame(['infinix-note-60-pro'], array_column($held, 'id'));
    }

    public function testUnknownUpdatesNeverBeatSixConfirmedYears(): void
    {
        $scores = Scorer::scoreAll(self::phones(), 2026);
        self::assertGreaterThan($scores['itel-city-300i']['longevity'], $scores['galaxy-a57']['longevity']);
    }

    public function testFinderHidesUnavailablePhonesAndNeverLeadsWithTheA07(): void
    {
        foreach (['camera', 'gaming', 'battery', 'long_life', 'parents', 'student_work'] as $need) {
            foreach ([40000, 60000, 100000, 200000] as $budget) {
                $groups = Finder::find(self::phones(), ['budget' => $budget, 'need' => $need], new \DateTimeImmutable('2026-12-24'));
                $all = array_merge(...array_values($groups));
                self::assertSame([], array_intersect($all, ['redmi-14c', 'spark-40', 'galaxy-a26', 'infinix-note-60-pro']));
                self::assertSame(count($all), count(array_unique($all)));
                foreach ($groups as $ids) {
                    self::assertNotSame('galaxy-a07', $ids[0] ?? null);
                }
            }
        }
    }
}
```

- [x] **Step 2: Check that it fails**

Run: `cd engine && vendor/bin/phpunit tests/PilotTest.php`
Expected: FAIL with `Failed to open stream: No such file or directory`

- [x] **Step 3: Write the code**

`engine/bin/import-pilot.php`:

```php
<?php
// Turns the checked pilot data into engine records: php bin/import-pilot.php <pilot/phones.json> <output.json>
declare(strict_types=1);

$stock = ['in stock' => 'in_stock', '1 left' => 'in_stock', 'out of stock' => 'out_of_stock', 'discontinued' => 'discontinued'];
$brands = ['redmi-14c' => 'Xiaomi', 'spark-40' => 'Tecno', 'itel-city-300i' => 'itel', 'redmi-note-15-pro' => 'Xiaomi', 'vivo-v80-lite' => 'vivo', 'infinix-note-60-pro' => 'Infinix'];

// Facts read from the saved pages, grouped by the site that states them. A fact nobody found is left out.
// Sensor size is in inches: 1/2.76" is 0.362. "Six years of updates" is counted from the launch year.
$extra = [
    'redmi-14c' => ['whatmobile' => ['storage_speed' => 'emmc5.1', 'ultrawide' => false, 'video_lines' => 1080, 'charge_watts' => 18], 'notebookcheck' => ['updates_until' => 2028, 'camera_review' => 5.5, 'wifi_hours' => 16.3, 'max_temp_c' => 42.6]],
    'galaxy-a07' => [
        'whatmobile' => ['storage_speed' => 'emmc5.1', 'sensor_size' => 0.362, 'ois' => false, 'ultrawide' => false, 'charge_watts' => 25, 'water_rating' => 54],
        'samsung.com' => ['video_lines' => 1080, 'updates_until' => 2031],
    ],
    'spark-40' => ['whatmobile' => ['ultrawide' => false, 'video_lines' => 1440, 'charge_watts' => 45, 'water_rating' => 64]],
    'itel-city-300i' => ['mobilepricepakistan' => ['charge_watts' => 18, 'water_rating' => 65]],
    'galaxy-a18' => [
        'whatmobile' => ['sensor_size' => 0.362, 'ois' => true, 'ultrawide' => true, 'video_lines' => 1080, 'charge_watts' => 25],
        'notebookcheck' => ['storage_speed' => 'ufs3.0', 'updates_until' => 2032, 'water_rating' => 64, 'glass' => 'gorilla3', 'camera_review' => 5.2, 'wifi_hours' => 13.4, 'max_temp_c' => 43.8],
    ],
    'galaxy-a26' => [
        'whatmobile' => ['sensor_size' => 0.362, 'ois' => true, 'ultrawide' => true, 'charge_watts' => 25, 'water_rating' => 67],
        'samsung.com' => ['video_lines' => 2160, 'updates_until' => 2031, 'glass' => 'victus_plus', 'bands_5g' => ['n28', 'n40', 'n41', 'n78']],
    ],
    'redmi-note-15-pro' => [
        'mi.com' => ['storage_speed' => 'ufs2.2', 'sensor_size' => 0.714, 'ois' => true, 'ultrawide' => true, 'video_lines' => 1080, 'charge_watts' => 45, 'water_rating' => 65],
        'notebookcheck' => ['updates_until' => 2032, 'glass' => 'victus2', 'camera_review' => 6.4, 'wifi_hours' => 20.3, 'max_temp_c' => 38.1],
    ],
    'vivo-v80-lite' => [
        'whatmobile' => ['sensor_size' => 0.341, 'ois' => false, 'ultrawide' => false, 'video_lines' => 2160],
        'vivo.com' => ['storage_speed' => 'ufs3.1', 'charge_watts' => 44, 'water_rating' => 68, 'bands_5g' => ['n28', 'n40', 'n41', 'n78']],
        'gsmarena' => ['updates_until' => 2031],
    ],
    'infinix-note-60-pro' => [
        'whatmobile' => ['storage_speed' => 'ufs2.2', 'ois' => true, 'ultrawide' => true, 'video_lines' => 2160, 'charge_watts' => 90, 'water_rating' => 64, 'glass' => 'gorilla7i'],
        'gsmarena' => ['updates_until' => 2031],
    ],
    'galaxy-a57' => [
        'whatmobile' => ['sensor_size' => 0.641, 'ois' => true, 'ultrawide' => true, 'charge_watts' => 45, 'water_rating' => 68],
        'samsung.com' => ['video_lines' => 2160, 'updates_until' => 2032, 'glass' => 'victus_plus', 'bands_5g' => ['n28', 'n40', 'n41', 'n78']],
        'notebookcheck' => ['storage_speed' => 'ufs3.1', 'camera_review' => 7.5, 'wifi_hours' => 14.9, 'max_temp_c' => 47.8],
    ],
];

$pilot = json_decode(file_get_contents($argv[1]), true, flags: JSON_THROW_ON_ERROR);
$records = [];
foreach ($pilot['phones'] as $p) {
    $from = function (string $site) use ($p): string {
        foreach ($p['sources'] as $url) {
            if (str_contains($url, $site)) {
                return $url;
            }
        }
        throw new RuntimeException("{$p['id']} has no source on $site");
    };
    $fact = fn (mixed $value, string $site): array => ['value' => $value, 'source' => $from($site), 'checked' => $pilot['checked']];
    preg_match('/^(\d+)GB \+ (\d+)GB$/', $p['variant'], $size);
    $facts = [
        'list_price' => $fact($p['list_price'], 'whatmobile'),
        'shop_price' => $fact($p['shop_price'], 'priceoye'),
        'stock' => $fact($stock[$p['stock']], 'priceoye'),
        'network' => $fact($p['net'], 'whatmobile'),
        'ram_gb' => $fact((int) $size[1], 'whatmobile'),
        'storage_gb' => $fact((int) $size[2], 'whatmobile'),
        'battery_mah' => $fact((int) $p['battery'], 'whatmobile'),
    ];
    foreach ($extra[$p['id']] as $site => $values) {
        foreach ($values as $name => $value) {
            $facts[$name] = $fact($value, $site);
        }
    }
    // Common issues the owner approved on 2026-12-24.
    $issues = match ($p['id']) {
        'galaxy-a07' => [['key' => 'touch-freeze', 'status' => 'active', 'owners' => 33, 'sources' => [$from('www.samsung.com'), $from('whatmobile')]]],
        'galaxy-a26' => [['key' => 'battery-drain', 'status' => 'active', 'owners' => 6, 'sources' => [$from('www.samsung.com'), $from('community.samsung.com')]]],
        default => [],
    };
    $records[] = ['id' => $p['id'], 'name' => $p['name'], 'brand' => $brands[$p['id']] ?? 'Samsung', 'variant' => $p['variant'], 'facts' => $facts, 'issues' => $issues];
}
file_put_contents($argv[2], json_encode($records, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . "\n");
echo count($records), " phones written\n";
```

`engine/bin/find.php`:

```php
<?php
// Try the finder: php bin/find.php <budget> <need> [5g] [date]
declare(strict_types=1);

require __DIR__ . '/../vendor/autoload.php';

use PhoneAdvisor\Finder;
use PhoneAdvisor\Phone;
use PhoneAdvisor\Scorer;

if ($argc < 3) {
    fwrite(STDERR, "Use: php bin/find.php <budget> <need> [5g] [date]\n");
    exit(1);
}
$rows = json_decode(file_get_contents(__DIR__ . '/../data/phones.json'), true, flags: JSON_THROW_ON_ERROR);
$phones = array_map(Phone::fromArray(...), $rows);
$byId = array_combine(array_column($rows, 'id'), $phones);
$today = new DateTimeImmutable($argv[4] ?? 'today');
$scores = Scorer::scoreAll($phones, (int) $today->format('Y'));
$wants = ['budget' => (int) $argv[1], 'need' => $argv[2], 'needs_5g' => ($argv[3] ?? '') === '5g'];
foreach (Finder::find($phones, $wants, $today) as $group => $ids) {
    echo strtoupper($group), $ids ? '' : ': none', "\n";
    foreach ($ids as $id) {
        printf("  %-26s Rs %s  match %.2f  confidence %s\n", $byId[$id]->name, number_format($byId[$id]->get('shop_price')), Finder::match($scores[$id], $wants['need']), $scores[$id]['confidence']);
    }
}
```

- [x] **Step 4: Import, then check everything passes**

Run: `cd engine && php bin/import-pilot.php ../pilot/phones.json data/phones.json`
Expected: `10 phones written`

Run: `cd engine && vendor/bin/phpunit tests`
Expected: `OK (47 tests, 202 assertions)`

Run: `cd engine && php bin/find.php 200000 camera any 2026-12-24`
Expected: Best match lists the Galaxy A57 5G, the Redmi Note 15 Pro and the itel City 300i 5G, which shows low confidence.

- [x] **Step 5: Commit**

```bash
git add engine && git commit -m "Run engine on the 10 pilot phones"
```

## Known limits of the 10-phone data

- No chip benchmark has been collected, so the performance score reflects only RAM and storage. Plan 3 must collect it before launch.
- Lab results were found for 4 of the 10 phones: Redmi 14C, Galaxy A18, Redmi Note 15 Pro and Galaxy A57.
- The order of the glass types is our own judgement from Corning's product line, not a drop test.
- Only 6 of the 10 phones can be bought, so "Longest lasting" is often empty. This should improve with 30 phones.
- A phone with unknown facts scores as average, so it can rank above a phone with known weak facts. The itel is third for camera only because most of its camera facts are missing. Plan 2 must show the confidence label on every result, and plan 3 must fill these gaps before launch.
- The itel brand site is not in `Checker::BRAND_SITES`, because its address was not checked. Until it is added, itel phones show "bands not confirmed".
