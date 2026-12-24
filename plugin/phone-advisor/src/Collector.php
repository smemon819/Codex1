<?php
declare(strict_types=1);

namespace PhoneAdvisor\Wp;

use PhoneAdvisor\Merge;
use PhoneAdvisor\Offers;
use PhoneAdvisor\Refresh;
use PhoneAdvisor\ShopPage;

/** Reads price and stock of every live phone once a night. It uses no AI. Several short runs make one night. */
final class Collector
{
    public const HOOK = 'phone_advisor_prices';
    private const STATE = 'phone_advisor_collector';
    private const ON = 'phone_advisor_shops_on';
    private const LOCK = 'phone_advisor';
    private const MAX_PAGES = 60;
    private const BAD_NIGHTS = 3;

    public function __construct(private readonly Fetcher $fetcher, private readonly \DateTimeImmutable $today)
    {
    }

    public static function register(): void
    {
        // Used only when the hosting has no timer of its own. A visit starts it, so it stays short.
        add_action(self::HOOK, fn () => (new self(new Fetcher(), View::today()))->prices(20));
    }

    /** @return list<string> shops the owner has switched on */
    public static function shopsOn(): array
    {
        return array_values(array_intersect(ShopPage::SHOPS, (array) get_option(self::ON, [])));
    }

    /** @param list<string> $shops */
    public static function switchOn(array $shops): void
    {
        update_option(self::ON, array_values(array_intersect(ShopPage::SHOPS, $shops)), false);
        wp_clear_scheduled_hook(self::HOOK);
        if (self::shopsOn()) {
            wp_schedule_event(time() + MINUTE_IN_SECONDS, 'hourly', self::HOOK);
        }
    }

    /** @return array{night: string, done: list<string>, ran: float, shops: array<string, array<string, mixed>>} */
    public static function state(): array
    {
        $state = (array) get_option(self::STATE, []) + ['night' => '', 'done' => [], 'ran' => 0.0, 'shops' => []];
        foreach (ShopPage::SHOPS as $shop) {
            $state['shops'][$shop] = ($state['shops'][$shop] ?? []) + ['read' => 0, 'failed' => 0, 'stopped' => '', 'problems' => [], 'good' => '', 'bad' => 0, 'mailed' => false, 'closed' => true];
        }
        return $state;
    }

    /**
     * Reads pages until the time is over or the night's list is done.
     *
     * @param ?\Closure(string): void $log
     * @return array{read: int, failed: int, left: int, busy: bool}
     */
    public function prices(int $seconds, bool $dryRun = false, int $limit = PHP_INT_MAX, ?\Closure $log = null): array
    {
        require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';
        $result = ['read' => 0, 'failed' => 0, 'left' => 0, 'busy' => false];
        $seconds = min($seconds, 600);
        if (!\WP_Upgrader::create_lock(self::LOCK, 15 * MINUTE_IN_SECONDS)) {
            return ['busy' => true] + $result;
        }
        try {
            function_exists('set_time_limit') && @set_time_limit($seconds + 60);
            $state = self::state();
            $night = $this->today->format('Y-m-d');
            if ($state['night'] !== $night) {
                $state = $this->newNight($state, $night);
            }
            $this->fetcher->lastRun((float) $state['ran']);
            $end = $this->fetcher->now() + $seconds;
            $left = $this->pages($state);
            while ($left && $result['read'] + $result['failed'] < $limit) {
                // Shops take turns: the one that may be asked first goes next.
                $waits = array_map(fn (array $pages): float => $this->fetcher->wait($pages[0]['url']), $left);
                $shop = array_keys($waits, min($waits), true)[0];
                if ($this->fetcher->now() + $waits[$shop] >= $end) {
                    break;
                }
                $page = array_shift($left[$shop]);
                $state['done'][] = md5($page['url']);
                $of = &$state['shops'][$shop];
                try {
                    $line = $this->read($page, $dryRun);
                    $of['read']++;
                    $result['read']++;
                } catch (\Throwable $e) {
                    // Any fault concerns this page only. The night goes on with the others.
                    $line = 'FAILED: ' . $e->getMessage();
                    $of['failed']++;
                    $result['failed']++;
                    $of['problems'] = array_slice([...$of['problems'], [$page['url'], $e->getMessage()]], -20);
                    if ($e instanceof FetchStopped) {
                        $of['stopped'] = $e->getMessage();
                        $left[$shop] = [];
                    }
                }
                unset($of);
                $log && $log("{$page['url']}  $line");
                $left = array_filter($left);
                $state['ran'] = $this->fetcher->now();
                $dryRun || update_option(self::STATE, $state, false);
            }
            $result['left'] = array_sum(array_map(count(...), $left));
            if (!$dryRun) {
                $state = $this->close($state, array_diff(ShopPage::SHOPS, array_keys($left)));
                $state['ran'] = $this->fetcher->now();
                update_option(self::STATE, $state, false);
            }
        } finally {
            \WP_Upgrader::release_lock(self::LOCK);
        }
        return $result;
    }

    /**
     * Pages still to read tonight, the longest unchecked first.
     *
     * @return array<string, non-empty-list<array{shop: string, url: string, phone: string, sizes: list<string>, checked: string}>>
     */
    private function pages(array $state): array
    {
        $pages = [];
        foreach (Store::all() as $id => $row) {
            foreach ($row['variants'] as $size) {
                foreach ($size['offers'] ?? [] as $offer) {
                    if (!in_array($offer['shop'], self::shopsOn(), true) || $state['shops'][$offer['shop']]['stopped'] !== '') {
                        continue;
                    }
                    $page = &$pages[$offer['shop']][$offer['url']];
                    $page ??= ['shop' => $offer['shop'], 'url' => $offer['url'], 'phone' => $id, 'sizes' => [], 'checked' => $offer['checked']];
                    $page['sizes'][] = $size['variant'];
                    $page['checked'] = min($page['checked'], $offer['checked']);
                    unset($page);
                }
            }
        }
        foreach ($pages as $shop => $list) {
            usort($list, fn (array $a, array $b) => [$a['checked'], $a['url']] <=> [$b['checked'], $b['url']]);
            $room = max(0, self::MAX_PAGES - $state['shops'][$shop]['read'] - $state['shops'][$shop]['failed']);
            $pages[$shop] = array_slice(array_values(array_filter($list, fn (array $p) => !in_array(md5($p['url']), $state['done'], true))), 0, $room);
        }
        return array_filter($pages);
    }

    /** Reads one page and sends what it says to the checker. */
    private function read(array $page, bool $dryRun): string
    {
        $found = ShopPage::read($page['shop'], $this->fetcher->get($page['url']), count($page['sizes']) === 1 ? $page['sizes'][0] : null);
        $missing = array_diff($page['sizes'], array_keys($found));
        if ($missing) {
            throw new \UnexpectedValueException(implode(', ', $missing) . ' is not on the page any more');
        }
        $offers = [];
        foreach ($page['sizes'] as $size) {
            $offers[$size][] = ['shop' => $page['shop']] + $found[$size] + ['url' => $page['url'], 'checked' => $this->today->format('Y-m-d')];
        }
        if ($dryRun) {
            return $this->compare($page['phone'], $offers);
        }
        $result = Store::proposePrices($page['phone'], $offers, $this->today);
        if ($result['rejected']) {
            throw new \UnexpectedValueException(implode('; ', $result['rejected']));
        }
        return ($result['changed'] ? 'changed' : 'same') . ($result['held'] ? ', waits: ' . implode('; ', $result['held']) : '');
    }

    /** Says what a real run would do. */
    private function compare(string $id, array $offers): string
    {
        $row = Store::all()[$id];
        $lines = [];
        foreach ($offers as $size => [$offer]) {
            ['row' => $new, 'reasons' => $reasons] = Refresh::offer($row, $size, $offer, $this->today);
            $price = $offer['price'] ? 'Rs ' . number_format($offer['price']) : 'no price';
            $lines[] = "$size $price, " . str_replace('_', ' ', $offer['stock']) . ': ' . ($reasons ? 'would wait: ' . implode('; ', $reasons) : (Merge::same($row, $new) ? 'same as the site' : 'would change'));
        }
        return implode(' | ', $lines);
    }

    /** Judges the shops whose list is done, and writes to the owner once when a shop has failed for several nights. */
    private function close(array $state, array $finished): array
    {
        foreach ($finished as $shop) {
            $of = &$state['shops'][$shop];
            if (!$of['closed'] && $of['read'] + $of['failed'] > 0) {
                $of['closed'] = true;
                if ($of['stopped'] === '' && $of['read'] >= $of['failed']) {
                    $of = ['bad' => 0, 'mailed' => false, 'good' => $state['night']] + $of;
                } else {
                    $of['bad']++;
                }
            }
            unset($of);
        }
        $bad = array_filter($state['shops'], fn (array $of) => $of['bad'] >= self::BAD_NIGHTS && !$of['mailed']);
        if ($bad) {
            $lines = array_map(fn (string $shop, array $of): string => Offers::SHOPS[$shop]['name'] . ": {$of['bad']} nights. " . ($of['stopped'] ?: ($of['problems'][0][1] ?? '')), array_keys($bad), $bad);
            $text = "The nightly price job could not read these shops:\n\n" . implode("\n", $lines) . "\n\nTheir prices leave the site " . Offers::FRESH_DAYS . " days after the last good check. Other shops are not affected.\n\n" . Admin::url('collector');
            if (wp_mail(get_option('admin_email'), 'Phone Advisor: a shop cannot be read', $text)) {
                foreach (array_keys($bad) as $shop) {
                    $state['shops'][$shop]['mailed'] = true;
                }
            }
        }
        return $state;
    }

    private function newNight(array $state, string $night): array
    {
        // A night that ran out of time is judged now, on the pages it did try.
        $state = $this->close($state, ShopPage::SHOPS);
        foreach ($state['shops'] as $shop => $of) {
            $state['shops'][$shop] = ['read' => 0, 'failed' => 0, 'stopped' => '', 'problems' => [], 'closed' => false] + $of;
        }
        return ['night' => $night, 'done' => []] + $state;
    }
}
