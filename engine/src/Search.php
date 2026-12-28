<?php
declare(strict_types=1);

namespace PhoneAdvisor;

/** Turns what a visitor types into name words, filters and sorting. Works in English, Urdu and Roman Urdu, from a fixed list. */
final class Search
{
    private const SORT = [
        'price' => ['sasta', 'sasti', 'saste', 'cheap', 'budget', 'سستا', 'سستی', 'سستے'],
        'battery' => ['battery', 'batery', 'بیٹری'],
        'camera' => ['camera', 'camra', 'kamera', 'photo', 'کیمرا', 'کیمرہ', 'تصویر'],
        'performance' => ['gaming', 'game', 'games', 'pubg', 'fast', 'tez', 'گیمنگ', 'گیم', 'تیز'],
        'durability' => ['mazboot', 'مضبوط'],
    ];
    private const FEATURES = ['5g' => ['5g'], 'nfc' => ['nfc'], 'amoled' => ['amoled']];
    /** Words that say nothing about which phone is wanted. */
    private const SKIP = ['mobile', 'mobiles', 'phone', 'phones', 'fone', 'smartphone', 'best', 'good', 'new', 'the', 'a', 'for', 'in', 'with', 'under', 'price', 'rs', 'pakistan',
        'acha', 'achha', 'achi', 'achhi', 'ache', 'wala', 'wali', 'wale', 'ka', 'ki', 'ke', 'ko', 'mein', 'tak', 'liye', 'chahiye',
        'موبائل', 'فون', 'اچھا', 'اچھی', 'اچھے', 'والا', 'والی', 'والے', 'کا', 'کی', 'کے', 'کو', 'میں', 'تک', 'لیے', 'چاہیے', 'قیمت', 'روپے', 'پاکستان'];
    private const NAMES = ['سام سنگ' => 'samsung', 'سامسنگ' => 'samsung', 'شاؤمی' => 'xiaomi', 'شیاؤمی' => 'xiaomi', 'ریڈمی' => 'redmi', 'انفینکس' => 'infinix', 'ٹیکنو' => 'tecno',
        'ویوو' => 'vivo', 'اوپو' => 'oppo', 'ریئلمی' => 'realme', 'ریلمی' => 'realme', 'آنر' => 'honor', 'آئیٹل' => 'itel', 'موٹرولا' => 'motorola', 'نوٹ' => 'note', 'گلیکسی' => 'galaxy',
        'آئی فون' => 'iphone', 'آئیفون' => 'iphone', 'ایپل' => 'apple', 'پروسیسر' => 'پروسیسر', 'پرو' => 'pro', 'میکس' => 'max'];

    /** @return array{words: list<string>, sort: ?string, features: list<string>, max: ?int} */
    public static function read(string $text): array
    {
        $text = strtr(mb_strtolower(mb_substr($text, 0, 80)), self::NAMES + array_combine(mb_str_split('۰۱۲۳۴۵۶۷۸۹'), range(0, 9)));
        $found = ['words' => [], 'sort' => null, 'features' => [], 'max' => null];
        // "50000", "50,000", "50k" and "50 hazar" are budgets.
        $text = preg_replace_callback('/\b(\d{2,3})(?:\s*(?:k|hazar|hazaar|ہزار)(?!\w)|,?000\b)/u', function (array $m) use (&$found): string {
            $found['max'] = (int) $m[1] * 1000;
            return ' ';
        }, $text) ?? '';
        foreach (preg_split('/[^\p{L}\p{M}\p{N}+]+/u', $text, -1, PREG_SPLIT_NO_EMPTY) as $word) {
            foreach (self::SORT as $sort => $words) {
                if (in_array($word, $words, true)) {
                    $found['sort'] ??= $sort;
                    continue 2;
                }
            }
            foreach (self::FEATURES as $feature => $words) {
                if (in_array($word, $words, true)) {
                    $found['features'][] = $feature;
                    continue 2;
                }
            }
            if (!in_array($word, self::SKIP, true)) {
                $found['words'][] = $word;
            }
        }
        return $found;
    }

    /** @param list<string> $words */
    public static function matches(Phone $phone, array $words): bool
    {
        $name = mb_strtolower("{$phone->brand} {$phone->name}");
        foreach ($words as $word) {
            $storage = in_array($word, ['64', '128', '256', '512'], true) && str_ends_with($phone->variant, " {$word}GB");
            if (!$storage && !str_contains($name, $word)) {
                return false;
            }
        }
        return true;
    }
}
