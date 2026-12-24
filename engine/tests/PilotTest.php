<?php
declare(strict_types=1);

namespace PhoneAdvisor\Tests;

use PhoneAdvisor\Checker;
use PhoneAdvisor\Finder;
use PhoneAdvisor\Phone;
use PhoneAdvisor\Scorer;
use PHPUnit\Framework\TestCase;

/** Runs the engine on the 10 phones the owner checked by hand. */
final class PilotTest extends TestCase
{
    /** @return list<Phone> */
    private static function phones(): array
    {
        $rows = json_decode(file_get_contents(__DIR__ . '/../data/phones.json'), true, flags: JSON_THROW_ON_ERROR);
        return array_merge(...array_map(Phone::fromModel(...), $rows));
    }

    public function testNoPilotRecordIsRejected(): void
    {
        self::assertCount(18, self::phones());
        foreach (self::phones() as $phone) {
            self::assertSame('hold', Checker::check(null, $phone)['decision'], $phone->id);
        }
    }

    public function testOnlyTheTwoLargeGapsAreHeldOnASecondRun(): void
    {
        $held = array_filter(self::phones(), fn (Phone $p) => Checker::check($p, $p)['decision'] === 'hold');
        self::assertSame(['galaxy-a07-4-128', 'infinix-note-60-pro-8-256'], array_column($held, 'id'));
    }

    public function testUnknownUpdatesNeverBeatSixConfirmedYears(): void
    {
        $scores = Scorer::scoreAll(self::phones(), 2026);
        self::assertGreaterThan($scores['itel-city-300i-6-128']['longevity'], $scores['galaxy-a57-8-256']['longevity']);
    }

    public function testFinderHidesUnavailablePhonesAndNeverLeadsWithTheA07(): void
    {
        foreach (['camera', 'gaming', 'battery', 'long_life', 'parents', 'student_work'] as $need) {
            foreach ([40000, 60000, 100000, 200000] as $budget) {
                $groups = Finder::find(self::phones(), ['budget' => $budget, 'need' => $need], new \DateTimeImmutable('2026-12-24'));
                $all = array_map(fn (string $id) => preg_replace('/-\d+-\d+$/', '', $id), array_merge(...array_values($groups)));
                self::assertSame([], array_intersect($all, ['redmi-14c', 'spark-40', 'galaxy-a26', 'infinix-note-60-pro']));
                self::assertSame(count($all), count(array_unique($all)));
                foreach ($groups as $ids) {
                    self::assertStringStartsNotWith('galaxy-a07', $ids[0] ?? '');
                }
            }
        }
    }
}
