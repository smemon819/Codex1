<?php
declare(strict_types=1);

namespace PhoneAdvisor\Wp;

use PhoneAdvisor\Offers;
use PhoneAdvisor\Phone;
use PhoneAdvisor\ShopPage;

/** The owner's screens: changes that wait for approval, price entry, and history with undo. */
final class Admin
{
    private const CAN = 'manage_options';
    private const HISTORY = 50;
    private const SCREENS = ['waiting' => 'Waiting', 'prices' => 'Prices', 'history' => 'History', 'collector' => 'Collector'];

    public static function register(): void
    {
        add_action('admin_menu', self::menu(...));
        add_action('admin_post_phone_advisor', self::handle(...));
    }

    private static function menu(): void
    {
        $waiting = current_user_can(self::CAN) ? Store::countHeld() : 0;
        $badge = $waiting ? " <span class=\"awaiting-mod\"><span class=\"pending-count\">$waiting</span></span>" : '';
        add_menu_page('Phone Advisor', "Phone Advisor$badge", self::CAN, 'phone-advisor', self::page(...), 'dashicons-smartphone', 26);
    }

    /** Every button on these screens posts here. */
    private static function handle(): void
    {
        if (!current_user_can(self::CAN)) {
            wp_die('You are not allowed to do this.', '', ['response' => 403]);
        }
        check_admin_referer('phone_advisor');
        $in = array_map(fn (mixed $v): string => is_string($v) ? trim($v) : '', wp_unslash($_POST));
        $do = $in['do'] ?? '';
        $id = (int) ($in['id'] ?? 0);
        $changed = 'Nothing was changed. This phone or this change was updated after you opened the page. Please look again.';
        [$ok, $message] = match ($do) {
            'approve' => Store::approve($id) ? [true, 'Approved. The change is live.'] : [false, $changed],
            'refuse' => Store::refuse($id) ? [true, 'Refused. The live page stays as it was.'] : [false, $changed],
            'undo' => Store::undo($id) ? [true, 'Undone. The old version is live again.'] : [false, $changed],
            'offer' => self::saveOffer($in),
            'shops' => self::saveShops($in),
            'run' => self::runNow(),
            default => [false, 'Unknown action.'],
        };
        set_transient('phone_advisor_message_' . get_current_user_id(), [$ok, $message], 60);
        $screen = ['undo' => 'history', 'offer' => 'prices', 'shops' => 'collector', 'run' => 'collector'][$do] ?? 'waiting';
        wp_safe_redirect(self::url($screen, $do === 'offer' ? ['phone' => $in['phone'] ?? ''] : []));
        exit;
    }

    /**
     * @param array<string, string> $in
     * @return array{bool, string}
     */
    private static function saveShops(array $in): array
    {
        Collector::switchOn(array_values(array_filter(ShopPage::SHOPS, fn (string $shop): bool => ($in["shop_$shop"] ?? '') === '1')));
        return [true, Collector::shopsOn() ? 'Saved. These shops are read every night.' : 'Saved. No shop is read.'];
    }

    /** @return array{bool, string} */
    private static function runNow(): array
    {
        if (!Collector::shopsOn()) {
            return [false, 'Switch on a shop first.'];
        }
        $result = (new Collector(new Fetcher(), View::today()))->prices(20);
        return $result['busy'] ? [false, 'Another run is working now. Try again in a few minutes.']
            : [$result['failed'] === 0, "{$result['read']} pages read, {$result['failed']} failed, {$result['left']} left for today."];
    }

    /**
     * @param array<string, string> $in
     * @return array{bool, string}
     */
    private static function saveOffer(array $in): array
    {
        $price = preg_replace('/[\s,]/', '', $in['price'] ?? '');
        $result = Store::setOffer($in['phone'] ?? '', $in['size'] ?? '', [
            'shop' => $in['shop'] ?? '',
            'price' => preg_match('/^\d{1,7}$/', $price) ? (int) $price : 0,
            'stock' => $in['stock'] ?? '',
            'pta' => ['yes' => true, 'no' => false][$in['pta'] ?? ''] ?? null,
            'url' => $in['url'] ?? '',
        ], View::today());
        return match ($result['decision']) {
            'publish' => [true, 'Saved. The price is live.'],
            'hold' => [true, 'Saved, but it waits for your approval: ' . implode('; ', $result['reasons'])],
            default => [false, 'Not saved: ' . implode('; ', $result['reasons'])],
        };
    }

    private static function page(): void
    {
        $screen = is_string($_GET['screen'] ?? null) && isset(self::SCREENS[$_GET['screen']]) ? $_GET['screen'] : 'waiting';
        $key = 'phone_advisor_message_' . get_current_user_id();
        $message = get_transient($key);
        delete_transient($key);
        $live = Store::all();
        $data = match ($screen) {
            'waiting' => ['changes' => Store::changes('held'), 'total' => Store::countHeld()],
            'history' => self::history(is_string($_GET['older'] ?? null) ? min(100000, max(0, (int) $_GET['older'])) : 0),
            'collector' => ['state' => Collector::state(), 'on' => Collector::shopsOn()],
            'prices' => ['phone' => $live[is_string($_GET['phone'] ?? null) ? $_GET['phone'] : ''] ?? null],
        };
        (function () use ($screen, $message, $live, $data): void {
            extract($data);
            $screens = self::SCREENS;
            require PHONE_ADVISOR_DIR . '/templates/admin.php';
        })();
    }

    /** One more change than fits is asked for, to know if an older page exists. */
    private static function history(int $skip): array
    {
        $changes = Store::changes('published', self::HISTORY + 1, $skip);
        return [
            'changes' => array_slice($changes, 0, self::HISTORY),
            'newer' => $skip > 0 ? max(0, $skip - self::HISTORY) : null,
            'older' => count($changes) > self::HISTORY ? $skip + self::HISTORY : null,
        ];
    }

    /** @param array<string, string> $more */
    public static function url(string $screen, array $more = []): string
    {
        return add_query_arg(array_map(rawurlencode(...), ['page' => 'phone-advisor', 'screen' => $screen] + $more), admin_url('admin.php'));
    }

    /**
     * What is different between two versions of a phone.
     *
     * @return list<array{what: string, old: ?string, new: ?string, source: string}>
     */
    public static function diff(?string $old, string $new): array
    {
        $old = $old === null ? [] : self::items(json_decode($old, true));
        $new = self::items(json_decode($new, true));
        $rows = [];
        foreach ($new + $old as $what => $item) {
            $before = $old[$what]['value'] ?? null;
            $after = $new[$what]['value'] ?? null;
            if ($before !== $after) {
                $rows[] = ['what' => $what, 'old' => $before, 'new' => $after, 'source' => $item['source']];
            }
        }
        return $rows;
    }

    /** @return array<string, array{value: string, source: string}> every value of a phone under a name a person can read */
    private static function items(array $row): array
    {
        $items = [];
        $add = function (string $what, mixed $value, string $source = '') use (&$items): void {
            $items[$what] = ['value' => self::say($value), 'source' => $source];
        };
        $facts = function (string $prefix, array $facts) use ($add): void {
            foreach ($facts as $name => $fact) {
                $add($prefix . str_replace('_', ' ', $name), $fact['value'], $fact['source']);
            }
        };
        $add('name', $row['name']);
        $add('brand', $row['brand']);
        $facts('', $row['facts']);
        foreach ($row['variants'] as $size) {
            $facts("{$size['variant']}: ", $size['facts']);
            foreach ($size['offers'] ?? [] as $offer) {
                $shop = "{$size['variant']}, " . (Offers::SHOPS[$offer['shop']]['name'] ?? $offer['shop']);
                $add("$shop: price", $offer['price'], $offer['url']);
                $add("$shop: stock", $offer['stock'], $offer['url']);
                $add("$shop: PTA approved", $offer['pta'], $offer['url']);
                $add("$shop: link", $offer['url'], $offer['url']);
                $add("$shop: checked on", $offer['checked'], $offer['url']);
            }
        }
        foreach ($row['issues'] as $issue) {
            $add("common issue {$issue['key']}", "{$issue['status']}, {$issue['owners']} owners, " . implode(' ', $issue['sources']));
        }
        foreach (['en' => 'English', 'ur' => 'Urdu'] as $lang => $name) {
            foreach ($row['text'][$lang] ?? [] as $key => $text) {
                $add("$name text: " . str_replace('_', ' ', $key), $text);
            }
        }
        $add('source list', $row['sources'] ?? []);
        return $items;
    }

    private static function say(mixed $value): string
    {
        return match (true) {
            $value === true => 'yes',
            $value === false => 'no',
            $value === null => 'not stated',
            is_int($value) && $value >= 10000 => number_format($value),
            is_array($value) => implode("\n", array_map(self::say(...), $value)),
            is_string($value) && in_array($value, Phone::STOCK, true) => str_replace('_', ' ', $value),
            default => (string) $value,
        };
    }
}
