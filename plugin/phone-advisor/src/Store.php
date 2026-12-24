<?php
declare(strict_types=1);

namespace PhoneAdvisor\Wp;

use PhoneAdvisor\Checker;
use PhoneAdvisor\Phone;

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

    /**
     * Saves one shop's offer that a person has just checked.
     *
     * @param array{shop: string, price: int, stock: string, pta: ?bool, url: string} $offer
     * @return array{decision: string, reasons: list<string>}
     */
    public static function setOffer(string $phoneId, string $size, array $offer, \DateTimeImmutable $today): array
    {
        global $wpdb;
        $row = self::live($phoneId);
        $index = $row ? array_search($size, array_column($row['variants'], 'variant'), true) : false;
        if ($index === false) {
            return ['decision' => 'reject', 'reasons' => ['This phone or size does not exist.']];
        }
        // A new proposal would replace the waiting one, and that work would be lost without a word.
        if ($wpdb->get_var($wpdb->prepare("SELECT id FROM {$wpdb->prefix}pa_changes WHERE phone_id = %s AND status = 'held'", $phoneId))) {
            return ['decision' => 'reject', 'reasons' => ['This phone has a change waiting. Approve or refuse it first.']];
        }
        $offers = $row['variants'][$index]['offers'] ?? [];
        $place = array_search($offer['shop'], array_column($offers, 'shop'), true);
        $offers[$place === false ? count($offers) : $place] = $offer + ['checked' => $today->format('Y-m-d')];
        $row['variants'][$index]['offers'] = $offers;
        return self::propose($row, $today);
    }

    public static function countHeld(): int
    {
        global $wpdb;
        return (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}pa_changes WHERE status = 'held'");
    }

    /** True when the live phone is still what the change needs: its old data to approve, its new data to undo. */
    public static function fits(object $change): bool
    {
        return self::encode(self::live($change->phone_id)) === ($change->status === 'held' ? $change->old_data : $change->new_data);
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
        if (!$change || !self::fits($change)) {
            return false;
        }
        self::write($change->phone_id, $change->new_data);
        return self::decide($id, 'published');
    }

    /** Publishes the change that is waiting for this phone. There is never more than one. */
    public static function approveLatest(string $phoneId): bool
    {
        foreach (self::changes('held', 500) as $change) {
            if ($change->phone_id === $phoneId) {
                return self::approve((int) $change->id);
            }
        }
        return false;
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
        if (!$change || !self::fits($change)) {
            return false;
        }
        self::$rows = null;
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
        self::$rows = null;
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
