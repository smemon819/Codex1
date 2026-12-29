<?php
declare(strict_types=1);

namespace PhoneAdvisor\Tests;

use PhoneAdvisor\Checker;
use PhoneAdvisor\Offers;
use PhoneAdvisor\Phone;
use PHPUnit\Framework\TestCase;

/** Checks the file that is imported into WordPress. */
final class SiteDataTest extends TestCase
{
    public function testEveryPhoneIsReadyForBothLanguages(): void
    {
        $rows = json_decode(file_get_contents(__DIR__ . '/../data/site.json'), true, flags: JSON_THROW_ON_ERROR);
        self::assertCount(110, $rows);
        $sizes = 0;
        foreach ($rows as $row) {
            self::assertSame(array_keys($row['text']['en']), array_keys($row['text']['ur']));
            foreach (['en', 'ur'] as $lang) {
                self::assertCount(15, array_filter($row['text'][$lang]), "{$row['id']} $lang");
            }
            foreach (Phone::fromModel($row, new \DateTimeImmutable('2026-12-29')) as $phone) {
                $sizes++;
                self::assertNotSame('reject', Checker::check(null, $phone)['decision'], $phone->id);
                self::assertContains($phone->get('screen_type'), ['amoled', 'lcd']);
                self::assertNotSame([], $phone->offers);
                if (isset($phone->facts['covers'])) {
                    self::assertStringStartsWith('https://www.clair.pk/collections/', $phone->facts['covers']['source']);
                }
                self::assertSame([], array_merge(...array_map(Offers::errors(...), $phone->offers)));
            }
        }
        self::assertSame(155, $sizes);
    }
}
