<?php
declare(strict_types=1);

namespace PhoneAdvisor\Tests;

use PhoneAdvisor\Phone;

/** Builds valid phones for tests. Pass only the facts the test cares about. */
final class Make
{
    /** @param array<string, mixed> $facts */
    public static function phone(string $id, array $facts = [], array $issues = [], string $checked = '2026-12-24', string $variant = '8GB + 256GB', string $brand = 'Samsung', ?string $model = null): Phone
    {
        $facts += ['list_price' => 100000, 'shop_price' => 95000, 'stock' => 'in_stock', 'network' => '4G', 'storage_gb' => 256];
        $rows = [];
        foreach ($facts as $name => $value) {
            $rows[$name] = ['value' => $value, 'source' => 'https://www.samsung.com/pk/x', 'checked' => $checked];
        }
        return Phone::fromArray(['id' => $id, 'name' => $id, 'brand' => $brand, 'variant' => $variant, 'facts' => $rows, 'issues' => $issues, 'model' => $model]);
    }

    public static function issue(string $status = 'active', int $owners = 26, array $sources = ['https://www.samsung.com/pk/x', 'https://www.androidauthority.com/y']): array
    {
        return ['key' => 'touch-freeze', 'status' => $status, 'owners' => $owners, 'sources' => $sources];
    }
}
