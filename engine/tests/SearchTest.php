<?php
declare(strict_types=1);

namespace PhoneAdvisor\Tests;

use PhoneAdvisor\Phone;
use PhoneAdvisor\Search;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class SearchTest extends TestCase
{
    #[DataProvider('searches')]
    public function testReadsWhatPeopleType(string $text, array $expected): void
    {
        self::assertEquals(array_merge(['words' => [], 'sort' => null, 'features' => [], 'max' => null], $expected), Search::read($text));
    }

    public static function searches(): array
    {
        return [
            'name' => ['Redmi Note 15', ['words' => ['redmi', 'note', '15']]],
            'cheap' => ['sasta mobile', ['sort' => 'price']],
            'battery' => ['achi battery', ['sort' => 'battery']],
            'Urdu' => ['سام سنگ کا اچھا کیمرا', ['words' => ['samsung'], 'sort' => 'camera']],
            'iPhone in Urdu' => ['آئی فون ۱۷ پرو میکس', ['words' => ['iphone', '17', 'pro', 'max']]],
            '5G and budget' => ['5g phone 80 hazar tak', ['features' => ['5g'], 'max' => 80000]],
            'budget in k' => ['gaming under 50k', ['sort' => 'performance', 'max' => 50000]],
            'budget with comma' => ['100,000', ['max' => 100000]],
            'Urdu budget' => ['۵۰ ہزار تک موبائل', ['max' => 50000]],
            'storage is not a budget' => ['a07 128', ['words' => ['a07', '128']]],
            'only signs' => ['<script>%\'"', ['words' => ['script']]],
            'broken text' => ["\xff\xfe", []],
        ];
    }

    public function testEveryWordMustBeInTheName(): void
    {
        $phone = Make::phone('a');
        self::assertTrue(Search::matches($phone, ['samsung']));
        self::assertFalse(Search::matches($phone, ['samsung', 'zzz']));
        self::assertTrue(Search::matches(new Phone('b', 'Galaxy A07', 'Samsung', '4GB + 128GB', []), ['a07', '128']));
        self::assertFalse(Search::matches(new Phone('b', 'Galaxy A07', 'Samsung', '4GB + 64GB', []), ['a07', '128']));
    }
}
