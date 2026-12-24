<?php
declare(strict_types=1);

namespace PhoneAdvisor;

/** Puts one freshly read shop offer into a phone, or says why a person must look first. */
final class Refresh
{
    /**
     * @param array<string, mixed> $offer
     * @return array{row: array<string, mixed>, reasons: list<string>} the phone is unchanged when there are reasons
     */
    public static function offer(array $row, string $size, array $offer, \DateTimeImmutable $today): array
    {
        $index = array_search($size, array_column($row['variants'], 'variant'), true);
        if ($index === false) {
            throw new \InvalidArgumentException("{$row['id']} has no size $size");
        }
        $offers = $row['variants'][$index]['offers'] ?? [];
        $place = array_search($offer['shop'] ?? null, array_column($offers, 'shop'), true);
        $soldOut = ($offer['stock'] ?? null) === 'out_of_stock';
        if ($soldOut && $place !== false) {
            // A sold-out page often shows no price or a strange one. The last real price is needed to judge the phone when it is back.
            $offer['price'] = $offers[$place]['price'];
            $offer['stock'] = $offers[$place]['stock'] === 'discontinued' ? 'discontinued' : 'out_of_stock';
        }
        $errors = Offers::errors($offer);
        if ($errors) {
            return ['row' => $row, 'reasons' => $errors];
        }
        $new = $row;
        $offers[$place === false ? count($offers) : $place] = $offer;
        $new['variants'][$index]['offers'] = $offers;
        // A sold-out phone must leave the site at once. No warning may keep it there.
        $reasons = $soldOut ? [] : Checker::check(Phone::fromModel($row, $today)[$index], Phone::fromModel($new, $today)[$index])['reasons'];
        return ['row' => $reasons ? $row : $new, 'reasons' => $reasons];
    }
}
