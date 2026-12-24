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
