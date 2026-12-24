<?php
declare(strict_types=1);

namespace PhoneAdvisor\Wp;

use PhoneAdvisor\Offers;
use PhoneAdvisor\Phone;

/** The owner's screens: changes that wait for approval, price entry, and history with undo. */
final class Admin
{
    private const CAN = 'manage_options';
    private const SCREENS = ['waiting' => 'Waiting', 'prices' => 'Prices', 'history' => 'History'];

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
        $changed = 'Nothing was changed. This phone or this change was updated after you opened the page.';
        [$ok, $message] = match ($do) {
            'approve' => Store::approve($id) ? [true, 'Approved. The change is live.'] : [false, $changed],
            'refuse' => Store::refuse($id) ? [true, 'Refused. The live page stays as it was.'] : [false, $changed],
            'undo' => Store::undo($id) ? [true, 'Undone. The old version is live again.'] : [false, $changed],
            'offer' => self::saveOffer($in),
            default => [false, 'Unknown action.'],
        };
        set_transient('phone_advisor_message_' . get_current_user_id(), [$ok, $message], 60);
        $screen = ['undo' => 'history', 'offer' => 'prices'][$do] ?? 'waiting';
        wp_safe_redirect(self::url($screen, $do === 'offer' ? ['phone' => $in['phone'] ?? ''] : []));
        exit;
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
            'history' => ['changes' => Store::changes('published')],
            'prices' => ['phone' => $live[is_string($_GET['phone'] ?? null) ? $_GET['phone'] : ''] ?? null],
        };
        (function () use ($screen, $message, $live, $data): void {
            extract($data);
            $screens = self::SCREENS;
            require PHONE_ADVISOR_DIR . '/templates/admin.php';
        })();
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
