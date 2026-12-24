<?php
declare(strict_types=1);

namespace PhoneAdvisor\Tests;

use PhoneAdvisor\Labels;
use PhoneAdvisor\Phone;
use PhoneAdvisor\Scorer;
use PHPUnit\Framework\TestCase;

final class LabelsTest extends TestCase
{
    public function testLabelsOnTheCollectedPhones(): void
    {
        $rows = json_decode(file_get_contents(__DIR__ . '/../data/phones.json'), true, flags: JSON_THROW_ON_ERROR);
        $phones = array_merge(...array_map(fn (array $r) => Phone::fromModel($r), $rows));
        $scores = Scorer::scoreAll($phones, 2026);
        $labels = [];
        foreach ($phones as $phone) {
            $labels[$phone->id] = Labels::pick($phone, $scores[$phone->id]);
        }
        self::assertSame(['best' => ['longevity', 'fiveg', 'durability'], 'strongest' => null, 'weak' => 'heat'], $labels['galaxy-a57-8-256']);
        self::assertContains('battery', $labels['edge-70-fusion-12-256']['best']);
        self::assertSame('durability', $labels['moto-g37-4-128']['strongest']);
        self::assertSame([], $labels['itel-city-300i-6-128']['best']);
    }

    public function testAHighScoreWithUnknownFactsGetsNoLabel(): void
    {
        $phone = Make::phone('a');
        self::assertSame(['best' => [], 'strongest' => null, 'weak' => null], Labels::pick($phone, array_fill_keys(Scorer::NAMES, 9.0)));
    }

    public function testSaysHowMuchStandsBehindAScore(): void
    {
        $fact = fn (mixed $v): array => ['value' => $v, 'source' => 'https://example.com', 'checked' => '2026-12-24'];
        $phone = new Phone('a', 'A', 'B', '8GB + 128GB', ['network' => $fact('5G'), 'glass' => $fact('victus'), 'updates_until' => $fact(2030)]);
        self::assertSame('none', Labels::basis($phone, 'heat'));
        self::assertSame('part', Labels::basis($phone, 'durability'));
        self::assertSame('enough', Labels::basis($phone, 'longevity'));
        self::assertSame('none', Labels::basis($phone, 'fiveg'));
        self::assertSame('enough', Labels::basis(new Phone('a', 'A', 'B', '8GB + 128GB', ['network' => $fact('4G')]), 'fiveg'));
    }
}
