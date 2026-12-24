<?php
declare(strict_types=1);

namespace PhoneAdvisor\Wp;

/** Every fixed word on the public pages, in English and Urdu. */
final class Words
{
    private const ALL = [
        'other_language' => ['اردو میں پڑھیں', 'Read in English'],
        'all_phones' => ['All phones', 'تمام فون'],
        'list_title' => ['Phones you can buy in Pakistan today', 'پاکستان میں آج دستیاب فون'],
        'list_intro' => ['{n} phones, each with its lowest price today. Cheapest first.', '{n} فون، ہر ایک کی آج کی سب سے کم قیمت کے ساتھ۔ سب سے سستا پہلے۔'],
        'list_empty' => ['We have no fresh prices right now. Please check again soon.', 'ابھی ہمارے پاس تازہ قیمتیں نہیں ہیں۔ تھوڑی دیر بعد دوبارہ دیکھیں۔'],
        'phone_title' => ['{name} price in Pakistan, pros and cons', '{name} کی پاکستان میں قیمت، خوبیاں اور خامیاں'],
        'phone_description' => ['{name}: prices from {shops} shops, from Rs {price}. Battery, camera, heat, 5G and what owners say.', '{name}: {shops} دکانوں کی قیمتیں، {price} روپے سے شروع۔ بیٹری، کیمرا، گرمی، 5G اور خریداروں کی رائے۔'],
        'phone_description_one' => ['{name}: price from 1 shop, Rs {price}. Battery, camera, heat, 5G and what owners say.', '{name}: ایک دکان کی قیمت، {price} روپے۔ بیٹری، کیمرا، گرمی، 5G اور خریداروں کی رائے۔'],
        'phone_description_none' => ['{name}: battery, camera, heat, 5G and what owners say.', '{name}: بیٹری، کیمرا، گرمی، 5G اور خریداروں کی رائے۔'],
        'list_description' => ['Compare phone prices from Pakistani shops, with simple pros and cons in English and Urdu.', 'پاکستانی دکانوں سے فون کی قیمتوں کا موازنہ، آسان اردو میں خوبیاں اور خامیاں۔'],
        'best_for' => ['Best for', 'کس کے لیے بہترین'],
        'strongest' => ['Strongest point', 'سب سے اچھی بات'],
        'weak' => ['Not good for', 'کس کے لیے اچھا نہیں'],
        'prices' => ['Where to buy', 'کہاں سے خریدیں'],
        'rs' => ['Rs {n}', '{n} روپے'],
        'lowest' => ['Lowest price', 'سب سے کم قیمت'],
        'lowest_pta' => ['Lowest price with PTA approval', 'PTA منظوری کے ساتھ سب سے کم قیمت'],
        'save' => ['Rs {n} less than the next shop', 'اگلی دکان سے {n} روپے کم'],
        'same_price' => ['Two shops have this price', 'دو دکانوں پر یہی قیمت ہے'],
        'one_shop' => ['Only one shop has it in stock', 'صرف ایک دکان میں دستیاب ہے'],
        'checked' => ['Checked {date}', '{date} کو دیکھی گئی'],
        'pta_unstated' => ['PTA approval not stated. Ask the shop first.', 'PTA منظوری نہیں لکھی۔ پہلے دکان سے پوچھیں۔'],
        'price_note' => ['We show only shops that had the phone in stock when we checked. Prices change, so check the shop before you pay.', 'ہم صرف وہ دکانیں دکھاتے ہیں جہاں چیک کرتے وقت فون دستیاب تھا۔ قیمتیں بدلتی رہتی ہیں، اس لیے پیسے دینے سے پہلے دکان سے تصدیق کریں۔'],
        'not_available' => ['No shop we check has this phone in stock right now.', 'جن دکانوں کو ہم دیکھتے ہیں، ان میں یہ فون ابھی دستیاب نہیں۔'],
        'sizes_gone' => ['Not in stock right now', 'ابھی دستیاب نہیں'],
        'better_deal' => ['{big} costs only Rs {n} more than {small}.', '{big} کی قیمت {small} سے صرف {n} روپے زیادہ ہے۔'],
        'facts' => ['Quick facts', 'اہم باتیں'],
        'budget' => ['Value for money', 'قیمت کے لحاظ سے'],
        'camera' => ['Camera', 'کیمرا'],
        'battery_time' => ['Battery time', 'بیٹری ٹائم'],
        'heat' => ['Heat', 'گرم ہونا'],
        'five' => ['5G in Pakistan', 'پاکستان میں 5G'],
        'five_no' => ['No, 4G only', 'نہیں، صرف 4G'],
        'five_yes' => ['Yes, works on Pakistan\'s 5G bands', 'ہاں، پاکستان کے 5G بینڈز پر چلتا ہے'],
        'five_unknown' => ['5G phone, but bands not confirmed', '5G فون ہے، مگر بینڈز کی تصدیق نہیں ہوئی'],
        'glass' => ['Screen glass', 'اسکرین کا شیشہ'],
        'ip' => ['Water and dust', 'پانی اور گرد'],
        'screen' => ['Screen', 'اسکرین'],
        'battery' => ['Battery size', 'بیٹری کا سائز'],
        'updates' => ['Updates', 'اپ ڈیٹس'],
        'memory_card' => ['Memory card', 'میموری کارڈ'],
        'nfc' => ['NFC', 'NFC'],
        'yes' => ['Yes', 'ہاں'],
        'no' => ['No', 'نہیں'],
        'unknown' => ['Not confirmed for Pakistan', 'پاکستان کے لیے تصدیق نہیں ہوئی'],
        'pros' => ['Good things', 'خوبیاں'],
        'cons' => ['Bad things', 'خامیاں'],
        'issues' => ['Common issues', 'عام مسائل'],
        'reports' => ['What owners say', 'خریدار کیا کہتے ہیں'],
        'buy' => ['Buy it if', 'یہ فون لیں اگر'],
        'avoid' => ['Skip it if', 'یہ فون نہ لیں اگر'],
        'scores' => ['Scores out of 10', '10 میں سے اسکور'],
        'scores_note' => ['Scores come from a fixed formula using specs and lab tests. No shop or brand can pay to change them. When we do not know a fact, it counts as average.', 'اسکور ایک طے شدہ فارمولے سے، فون کی تفصیل اور لیب ٹیسٹ سے بنتے ہیں۔ کوئی دکان یا کمپنی پیسے دے کر انہیں نہیں بدل سکتی۔ جو بات معلوم نہ ہو، اسے درمیانہ گنا جاتا ہے۔'],
        'confidence_high' => ['We know most facts about this phone.', 'اس فون کی زیادہ تر معلومات موجود ہیں۔'],
        'confidence_medium' => ['Some facts about this phone are missing.', 'اس فون کی کچھ معلومات موجود نہیں۔'],
        'confidence_low' => ['Many facts about this phone are missing. Use these scores with care.', 'اس فون کی بہت سی معلومات موجود نہیں۔ ان اسکور پر زیادہ بھروسا نہ کریں۔'],
        'score_camera' => ['Camera', 'کیمرا'],
        'score_performance' => ['Speed and gaming', 'رفتار اور گیمنگ'],
        'score_battery' => ['Battery', 'بیٹری'],
        'score_heat' => ['Staying cool', 'ٹھنڈا رہنا'],
        'score_durability' => ['Strong body', 'مضبوطی'],
        'score_longevity' => ['Long use', 'لمبا عرصہ چلنا'],
        'score_fiveg' => ['5G', '5G'],
        'score_value' => ['Value for money', 'قیمت کے لحاظ سے'],
        'sources' => ['Where the facts come from', 'معلومات کہاں سے لی گئیں'],
        'months' => ['January,February,March,April,May,June,July,August,September,October,November,December', 'جنوری,فروری,مارچ,اپریل,مئی,جون,جولائی,اگست,ستمبر,اکتوبر,نومبر,دسمبر'],
    ];

    /** Plain text. Escape it on output. @param array<string, string|int> $fill */
    public static function get(string $key, string $lang, array $fill = []): string
    {
        $text = (self::ALL[$key] ?? throw new \InvalidArgumentException("No word for: $key"))[$lang === 'ur' ? 1 : 0];
        return strtr($text, array_combine(array_map(fn (string $k) => '{' . $k . '}', array_keys($fill)), array_map(strval(...), $fill)));
    }

    public static function date(string $date, string $lang): string
    {
        [$year, $month, $day] = array_map(intval(...), explode('-', $date));
        return "$day " . explode(',', self::get('months', $lang))[$month - 1] . " $year";
    }
}
