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
