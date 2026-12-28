<?php
declare(strict_types=1);

namespace PhoneAdvisor\Wp;

use PhoneAdvisor\Checker;
use PhoneAdvisor\Merge;
use PhoneAdvisor\Offers;
use PhoneAdvisor\Phone;
use PhoneAdvisor\Refresh;

/** Live phones and the history of every change. Nothing reaches the live table without the checker or a person. */
final class Store
{
    /** Text shown to visitors. Every one needs both languages. */
    public const TEXTS = ['pros', 'cons', 'issues', 'reports', 'buy', 'avoid', 'camera', 'battery_time', 'heat', 'budget', 'screen', 'glass', 'ip', 'battery', 'updates'];

    /** @var ?array<string, array<string, mixed>> live rows already read for this page */
    private static ?array $rows = null;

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
            kind varchar(10) NOT NULL DEFAULT 'content',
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
        // One page asks for this several times, for its title, links and content.
        if (self::$rows !== null) {
            return self::$rows;
        }
        $rows = [];
        foreach ($wpdb->get_results("SELECT id, data FROM {$wpdb->prefix}pa_phones ORDER BY id") as $row) {
            $rows[$row->id] = json_decode($row->data, true, flags: JSON_THROW_ON_ERROR);
        }
        return self::$rows = $rows;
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
            Phone::fromModel($row, $today);
        } catch (\Throwable $e) {
            return ['decision' => 'reject', 'reasons' => [$e->getMessage()]];
        }
        $id = $row['id'];
        if (!preg_match('/^[a-z0-9-]{2,60}$/', $id)) {
            return ['decision' => 'reject', 'reasons' => ['id may use only small letters, numbers and dashes']];
        }
        $live = self::live($id);
        $row = $live ? Merge::keepNewer($live, $row) : $row;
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
        $sizes = Phone::fromModel($row, $today);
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
        if ($live && Merge::same($live, $row)) {
            $live === $row || self::write($id, $live, $row);
            return ['decision' => 'publish', 'reasons' => []];
        }
        if (!$holds) {
            self::write($id, $live, $row);
        }
        self::record($id, 'content', $live, $row, $holds);
        return ['decision' => $holds ? 'hold' : 'publish', 'reasons' => $holds];
    }

    /**
     * Saves shop offers that were just checked. Safe ones go live at once. An odd one waits alone, so it never blocks the others.
     *
     * @param array<string, list<array<string, mixed>>> $offers by size
     * @param bool $typed true when a person typed the offer, false for the nightly job
     * @return array{changed: bool, held: list<string>, rejected: list<string>}
     */
    public static function proposePrices(string $id, array $offers, \DateTimeImmutable $today, bool $typed = false): array
    {
        $live = self::live($id);
        $waiting = self::waiting($id, 'prices');
        // Odd offers that wait already are judged again, because another shop's new price can explain them.
        $was = $waiting ? self::offersIn($waiting) : [];
        $sent = [];
        foreach ($offers as $size => $list) {
            foreach ($list as $offer) {
                $sent["$size|{$offer['shop']}"] = $offer;
            }
        }
        $open = $sent + $was;
        $row = $live;
        $rejected = $reasons = [];
        do {
            $progress = false;
            foreach ($open as $key => $offer) {
                $size = strstr($key, '|', true);
                if ($live === null || !in_array($size, array_column($row['variants'], 'variant'), true)) {
                    $rejected[] = 'This phone or size does not exist.';
                    unset($open[$key], $reasons[$key]);
                    continue;
                }
                ['row' => $new, 'reasons' => $why] = Refresh::offer($row, $size, $offer, $today);
                if (!$why) {
                    [$row, $progress] = [$new, true];
                    unset($open[$key], $reasons[$key]);
                } elseif (Offers::errors($offer)) {
                    array_push($rejected, ...$why);
                    unset($open[$key], $reasons[$key]);
                } else {
                    $reasons[$key] = array_map(fn (string $reason): string => "$size: $reason", $why);
                }
            }
        } while ($progress && $open);
        if ($live === null) {
            return ['changed' => false, 'held' => [], 'rejected' => $rejected];
        }
        if (!$typed) {
            foreach (array_intersect_key(self::refused($id), $open) as $key => $no) {
                // The owner said no to exactly this price. Asking every night would only teach them to stop reading.
                if (!isset($was[$key]) && Merge::sameOffer($no, $open[$key])) {
                    unset($open[$key], $reasons[$key]);
                }
            }
        }
        $changed = !Merge::same($live, $row);
        if ($row !== $live) {
            self::write($id, $live, $row);
        }
        if ($changed) {
            self::record($id, 'prices', $live, $row, []);
        }
        self::wait($id, $waiting, $was, $row, $open, array_merge(...array_values($reasons)));
        return ['changed' => $changed, 'held' => array_merge(...array_values(array_intersect_key($reasons, $sent))), 'rejected' => $rejected];
    }

    /**
     * Saves one shop's offer that a person has just checked.
     *
     * @param array{shop: string, price: int, stock: string, pta: ?bool, url: string} $offer
     * @return array{decision: string, reasons: list<string>}
     */
    public static function setOffer(string $phoneId, string $size, array $offer, \DateTimeImmutable $today): array
    {
        try {
            $result = self::proposePrices($phoneId, [$size => [$offer + ['checked' => $today->format('Y-m-d')]]], $today, true);
        } catch (\RuntimeException $e) {
            return ['decision' => 'reject', 'reasons' => [$e->getMessage()]];
        }
        return match (true) {
            $result['rejected'] !== [] => ['decision' => 'reject', 'reasons' => $result['rejected']],
            $result['held'] !== [] => ['decision' => 'hold', 'reasons' => $result['held']],
            default => ['decision' => 'publish', 'reasons' => []],
        };
    }

    public static function countHeld(): int
    {
        global $wpdb;
        return (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}pa_changes WHERE status = 'held'");
    }

    /** True when the part that this change touches is still as it was, so it can be approved or undone. */
    public static function fits(object $change): bool
    {
        [$old, $new] = [self::decode($change->old_data), self::decode($change->new_data)];
        $live = self::live($change->phone_id);
        if ($change->status === 'held') {
            return Merge::apply($live, $old, $new) !== null;
        }
        return $live !== null && ($old === null ? Merge::same($live, $new) : Merge::apply($live, $new, $old) !== null);
    }

    /** @return list<object> newest decision first, or newest proposal first when nothing is decided yet */
    public static function changes(string $status, int $limit = 50, int $skip = 0): array
    {
        global $wpdb;
        return $wpdb->get_results($wpdb->prepare("SELECT * FROM {$wpdb->prefix}pa_changes WHERE status = %s ORDER BY decided DESC, id DESC LIMIT %d OFFSET %d", $status, $limit, $skip));
    }

    /** Publishes a held change. Refuses when the same part of the live phone has changed since it was proposed. */
    public static function approve(int $id): bool
    {
        $change = self::change($id, 'held');
        if (!$change || !self::fits($change)) {
            return false;
        }
        $live = self::live($change->phone_id);
        try {
            self::write($change->phone_id, $live, Merge::apply($live, self::decode($change->old_data), self::decode($change->new_data)));
        } catch (\RuntimeException) {
            return false;
        }
        return self::decide($id, 'published');
    }

    /** Publishes the imported change that is waiting for this phone. There is never more than one. */
    public static function approveLatest(string $phoneId): bool
    {
        $change = self::waiting($phoneId, 'content');
        return $change && self::approve((int) $change->id);
    }

    public static function refuse(int $id): bool
    {
        return self::change($id, 'held') && self::decide($id, 'refused');
    }

    /** Puts back what this published change replaced, only while nothing newer has touched the same part. */
    public static function undo(int $id): bool
    {
        global $wpdb;
        $change = self::change($id, 'published');
        if (!$change || !self::fits($change)) {
            return false;
        }
        if ($change->old_data === null) {
            self::$rows = null;
            $wpdb->delete("{$wpdb->prefix}pa_phones", ['id' => $change->phone_id]);
        } else {
            $live = self::live($change->phone_id);
            try {
                self::write($change->phone_id, $live, Merge::apply($live, self::decode($change->new_data), self::decode($change->old_data)));
            } catch (\RuntimeException) {
                return false;
            }
        }
        return self::decide($id, 'undone');
    }

    private static function live(string $id): ?array
    {
        global $wpdb;
        $data = $wpdb->get_var($wpdb->prepare("SELECT data FROM {$wpdb->prefix}pa_phones WHERE id = %s", $id));
        return self::decode($data);
    }

    /** Keeps the list of odd prices that wait for the owner in step with what the shops say now. */
    private static function wait(string $id, ?object $waiting, array $was, array $row, array $open, array $reasons): void
    {
        global $wpdb;
        if (!$open) {
            $waiting && self::decide((int) $waiting->id, 'replaced');
            return;
        }
        $new = $row;
        foreach ($new['variants'] as $i => $size) {
            $offers = array_column($size['offers'] ?? [], null, 'shop');
            foreach ($open as $key => $offer) {
                if (strstr($key, '|', true) === $size['variant']) {
                    $offers[$offer['shop']] = $offer;
                }
            }
            $new['variants'][$i]['offers'] = array_values($offers);
        }
        $same = array_keys($was) === array_keys($open) && !array_filter($open, fn (array $offer, string $key) => !Merge::sameOffer($offer, $was[$key]), ARRAY_FILTER_USE_BOTH);
        if ($waiting && $same) {
            // The owner may have this change open in a tab. It keeps its number only while it still means the same prices.
            $wpdb->update("{$wpdb->prefix}pa_changes", ['old_data' => self::encode($row), 'new_data' => self::encode($new), 'reasons' => implode("\n", $reasons)], ['id' => $waiting->id, 'status' => 'held']);
            return;
        }
        self::record($id, 'prices', $row, $new, $reasons);
    }

    /** @return array<string, array<string, mixed>> the offers that this change puts in, by "size|shop" */
    private static function offersIn(object $change): array
    {
        $old = array_column(self::decode($change->old_data)['variants'], null, 'variant');
        $found = [];
        foreach (self::decode($change->new_data)['variants'] as $size) {
            $before = array_column($old[$size['variant']]['offers'] ?? [], null, 'shop');
            foreach ($size['offers'] ?? [] as $offer) {
                if (!Merge::sameOffer($offer, $before[$offer['shop']] ?? null)) {
                    $found["{$size['variant']}|{$offer['shop']}"] = $offer;
                }
            }
        }
        return $found;
    }

    /** @return array<string, array<string, mixed>> the last price the owner refused, by "size|shop" */
    private static function refused(string $phoneId): array
    {
        global $wpdb;
        $found = [];
        foreach ($wpdb->get_results($wpdb->prepare("SELECT old_data, new_data FROM {$wpdb->prefix}pa_changes WHERE phone_id = %s AND kind = 'prices' AND status = 'refused' ORDER BY id DESC LIMIT 20", $phoneId)) as $change) {
            $found += self::offersIn($change);
        }
        return $found;
    }

    private static function waiting(string $phoneId, string $kind): ?object
    {
        global $wpdb;
        return $wpdb->get_row($wpdb->prepare("SELECT * FROM {$wpdb->prefix}pa_changes WHERE phone_id = %s AND kind = %s AND status = 'held' ORDER BY id DESC LIMIT 1", $phoneId, $kind));
    }

    /**
     * Writes one line of history, or one change that waits when there are reasons.
     *
     * @param 'content'|'prices' $kind
     * @param list<string> $holds
     */
    private static function record(string $id, string $kind, ?array $old, array $new, array $holds): void
    {
        global $wpdb;
        // A newer proposal replaces the one still waiting. Waiting prices are handled in wait().
        if ($holds || $kind === 'content') {
            $wpdb->update("{$wpdb->prefix}pa_changes", ['status' => 'replaced'], ['phone_id' => $id, 'kind' => $kind, 'status' => 'held']);
        }
        $now = current_time('mysql', true);
        $wpdb->insert("{$wpdb->prefix}pa_changes", [
            'phone_id' => $id, 'kind' => $kind, 'old_data' => self::encode($old), 'new_data' => self::encode($new), 'reasons' => implode("\n", $holds),
            'status' => $holds ? 'held' : 'published', 'created' => $now, 'decided' => $holds ? null : $now,
        ]);
    }

    /** Saves a phone only while it is still what we read, so the owner and the nightly job cannot erase each other's work. */
    private static function write(string $id, ?array $read, array $row): void
    {
        global $wpdb;
        self::$rows = null;
        $table = "{$wpdb->prefix}pa_phones";
        $now = current_time('mysql', true);
        $saved = $read === $row || ($read === null
            ? $wpdb->insert($table, ['id' => $id, 'data' => self::encode($row), 'updated' => $now])
            : $wpdb->query($wpdb->prepare("UPDATE $table SET data = %s, updated = %s WHERE id = %s AND MD5(data) = %s", self::encode($row), $now, $id, md5(self::encode($read)))));
        if (!$saved) {
            throw new \RuntimeException('This phone changed at the same moment. Please try again.');
        }
    }

    private static function decode(?string $json): ?array
    {
        return $json === null ? null : json_decode($json, true, flags: JSON_THROW_ON_ERROR);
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
