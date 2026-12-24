<?php
declare(strict_types=1);

namespace PhoneAdvisor;

/** One phone in one exact variant. Every fact carries its own source and date. */
final class Phone
{
    /** The phone this variant belongs to. Variants of one phone share it. */
    public readonly string $model;

    public const STOCK = ['in_stock', 'out_of_stock', 'discontinued'];

    /**
     * @param array<string, array{value: mixed, source: string, checked: string}> $facts
     * @param list<array{key: string, status: string, owners: int, sources: list<string>}> $issues
     * @param list<array{shop: string, price: int, stock: string, pta: bool, url: string, checked: string}> $offers
     */
    public function __construct(
        public readonly string $id,
        public readonly string $name,
        public readonly string $brand,
        public readonly string $variant,
        public readonly array $facts,
        public readonly array $issues = [],
        ?string $model = null,
        public readonly array $offers = [],
    ) {
        $this->model = $model ?? $id;
    }

    /** @param array<string, mixed> $row */
    public static function fromArray(array $row): self
    {
        foreach (['id', 'name', 'brand', 'variant', 'facts'] as $key) {
            if (empty($row[$key])) {
                throw new \InvalidArgumentException("Phone record is missing: $key");
            }
        }
        return new self($row['id'], $row['name'], $row['brand'], $row['variant'], $row['facts'], $row['issues'] ?? [], $row['model'] ?? null, $row['offers'] ?? []);
    }

    /**
     * Turns one phone with several sizes into one record per size. Facts and issues at the top are shared.
     *
     * @param array<string, mixed> $row
     * With $today, the shop price and stock become those of the best shop that day.
     *
     * @return list<self>
     */
    public static function fromModel(array $row, ?\DateTimeImmutable $today = null): array
    {
        if (empty($row['variants'])) {
            throw new \InvalidArgumentException('Phone has no variants: ' . ($row['id'] ?? '?'));
        }
        $phones = [];
        foreach ($row['variants'] as $variant) {
            if (!preg_match('/^(\d+)GB \+ (\d+)GB$/', $variant['variant'] ?? '', $size)) {
                throw new \InvalidArgumentException('Variant must look like "8GB + 256GB" in ' . $row['id']);
            }
            $offer = $today ? Offers::best($variant['offers'] ?? [], $today) : null;
            foreach ($offer ? ['shop_price' => 'price', 'stock' => 'stock'] : [] as $fact => $key) {
                $variant['facts'][$fact] = ['value' => $offer[$key], 'source' => $offer['url'], 'checked' => $offer['checked']];
            }
            $phones[] = self::fromArray([
                'id' => "{$row['id']}-{$size[1]}-{$size[2]}",
                'model' => $row['id'],
                'variant' => $variant['variant'],
                'offers' => $variant['offers'] ?? [],
                'facts' => $variant['facts'] + $row['facts'],
            ] + $row);
        }
        return $phones;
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
