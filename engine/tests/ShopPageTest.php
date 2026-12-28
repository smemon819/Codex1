<?php
declare(strict_types=1);

namespace PhoneAdvisor\Tests;

use PhoneAdvisor\ShopPage;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ShopPageTest extends TestCase
{
    public function testPriceOyeReadsEverySize(): void
    {
        $page = Pages::priceoye(['blue' => ['256gb - 8gb ram' => ['69,995', 'In Stock', 4], '1tb - 12gb ram' => ['99,995', 'In Stock', 1]], 'red' => ['256gb - 8gb ram' => ['68,995', 'Out Of Stock', 0]]]);
        self::assertSame([
            '8GB + 256GB' => ['price' => 69995, 'stock' => 'in_stock', 'pta' => true],
            '12GB + 1024GB' => ['price' => 99995, 'stock' => 'in_stock', 'pta' => true],
        ], ShopPage::read('priceoye', $page));
    }

    public function testPriceOyePublicTagIsNotTrusted(): void
    {
        self::assertSame('out_of_stock', ShopPage::read('priceoye', Pages::priceoye(['x' => ['128gb - 4gb ram' => ['29,999', 'Out Of Stock', 0]]]))['4GB + 128GB']['stock']);
    }

    public function testInStockWithNoUnitsIsOutOfStock(): void
    {
        self::assertSame('out_of_stock', ShopPage::read('priceoye', Pages::priceoye(['x' => ['128gb - 4gb ram' => ['29,999', 'In Stock', 0]]]))['4GB + 128GB']['stock']);
    }

    public function testPtaIsUnknownWhenThePageDoesNotSay(): void
    {
        self::assertNull(ShopPage::read('priceoye', Pages::priceoye(['x' => ['128gb - 4gb ram' => ['29,999', 'In Stock', 2]]], ''))['4GB + 128GB']['pta']);
    }

    public function testWooShopsReadBothSizeOrders(): void
    {
        $page = Pages::woo([[['attribute_pa_storage' => '8gb-256gb'], 90000, true], [['attribute_pa_capacity' => '128gb6gb-12gb-extended-ram'], 58599, false]]);
        self::assertSame([
            '8GB + 256GB' => ['price' => 90000, 'stock' => 'in_stock', 'pta' => true],
            '6GB + 128GB' => ['price' => 58599, 'stock' => 'out_of_stock', 'pta' => true],
        ], ShopPage::read('techroid', $page));
    }

    public function testAdvanceWithoutASizeUsesTheOneWeKnow(): void
    {
        $page = Pages::woo([[['attribute_pa_color' => 'black'], 47999, true]]);
        self::assertSame(47999, ShopPage::read('advance', $page, ['6GB + 128GB'])['6GB + 128GB']['price']);
        $this->expectException(\UnexpectedValueException::class);
        ShopPage::read('advance', $page);
    }

    public function testMega(): void
    {
        self::assertSame(['8GB + 128GB' => ['price' => 73999, 'stock' => 'in_stock', 'pta' => true]], ShopPage::read('mega', Pages::mega('X-8GB-RAM-128GB-Storage-PTA-Approved', 73999)));
        self::assertSame(['8GB + 128GB' => ['price' => 63999, 'stock' => 'out_of_stock', 'pta' => false]], ShopPage::read('mega', Pages::mega('X-8GB-RAM-128GB-Storage-Non-PTA-Approved', 63999, 'OutOfStock')));
    }

    public function testShophiveNeverClaimsPta(): void
    {
        self::assertSame(['6GB + 128GB' => ['price' => 45999, 'stock' => 'in_stock', 'pta' => null]], ShopPage::read('shophive', Pages::shophive('Honor X6c 6GB 128GB', '45999')));
        self::assertSame('out_of_stock', ShopPage::read('shophive', Pages::shophive('Honor X6c 6GB 128GB', '45999', false))['6GB + 128GB']['stock']);
    }

    public function testASoldOutPhoneWithoutAPriceIsStillSoldOut(): void
    {
        $page = Pages::priceoye(['x' => ['128gb - 4gb ram' => ['0', 'Out Of Stock', 0]]]);
        self::assertSame(['price' => 0, 'stock' => 'out_of_stock', 'pta' => true], ShopPage::read('priceoye', $page)['4GB + 128GB']);
    }

    #[DataProvider('unreadable')]
    public function testUnreadablePageIsAnErrorNotAGuess(string $shop, string $page): void
    {
        $this->expectException(\UnexpectedValueException::class);
        ShopPage::read($shop, $page);
    }

    public static function unreadable(): array
    {
        $cases = [
            'zero price' => ['priceoye', Pages::priceoye(['x' => ['128gb - 4gb ram' => ['0', 'In Stock', 2]]])],
            'missing price' => ['priceoye', Pages::priceoye(['x' => ['128gb - 4gb ram' => ['', 'In Stock', 2]]])],
            'new size format' => ['priceoye', Pages::priceoye(['x' => ['Large' => ['29,999', 'In Stock', 2]]])],
            'no sizes' => ['priceoye', Pages::priceoye([])],
            'cut in the middle' => ['priceoye', substr(Pages::priceoye(['x' => ['128gb - 4gb ram' => ['29,999', 'In Stock', 2]]]), 0, -90)],
            'broken shop data' => ['techroid', 'data-product_variations="{oops"'],
            'shop data of another kind' => ['techroid', 'data-product_variations="[1,2]"'],
            'shop price missing' => ['techroid', 'data-product_variations="' . htmlspecialchars('[{"attributes":{"a":"8gb-256gb"},"is_in_stock":true}]') . '"'],
        ];
        foreach (ShopPage::SHOPS as $shop) {
            $cases["$shop empty"] = [$shop, ''];
            $cases["$shop robot check"] = [$shop, '<title>Just a moment...</title>'];
        }
        return $cases;
    }

    /** Shops never write the RAM of an iPhone, so the size comes from the sizes we already know. */
    public function testStorageAloneIsMatchedToTheKnownSize(): void
    {
        $known = ['8GB + 256GB', '8GB + 1024GB'];
        $same = fn (array $prices, array $found) => self::assertSame($prices, array_map(fn (array $o) => $o['price'], $found));
        $same(['8GB + 256GB' => 380645, '8GB + 1024GB' => 520000], ShopPage::read('priceoye', Pages::priceoye(['black' => ['256gb' => ['380,645', 'In Stock', 2], '512gb' => ['450,000', 'In Stock', 1], '1tb' => ['520,000', 'In Stock', 1]]]), $known));
        $woo = Pages::woo([[['attribute_pa_storage' => '256gb', 'attribute_pa_color' => 'black'], 370000, true], [['attribute_pa_storage' => '512gb', 'attribute_pa_color' => 'black'], 360000, true]]);
        $same(['8GB + 256GB' => 370000], ShopPage::read('techroid', $woo, ['8GB + 256GB']));
        $same(['8GB + 256GB' => 375000], ShopPage::read('mega', Pages::mega('Apple-iPhone-17-256GB-PTA-Approved', 375000), $known));
        $same(['8GB + 256GB' => 389999], ShopPage::read('shophive', Pages::shophive('Apple iPhone 17 256GB', '389999'), $known));
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('unclearStorage')]
    public function testUnclearStorageIsRefused(string $shop, string $page, array $known): void
    {
        $this->expectException(\UnexpectedValueException::class);
        ShopPage::read($shop, $page, $known);
    }

    public static function unclearStorage(): array
    {
        $oye = Pages::priceoye(['black' => ['256gb' => ['380,645', 'In Stock', 2]]]);
        return [
            'nothing known' => ['priceoye', $oye, []],
            'two sizes fit' => ['priceoye', $oye, ['8GB + 256GB', '12GB + 256GB']],
            'other storage at Mega' => ['mega', Pages::mega('Apple-iPhone-17-512GB', 375000), ['8GB + 256GB']],
            'other storage at Shophive' => ['shophive', Pages::shophive('Apple iPhone 17 512GB', '389999'), ['8GB + 256GB']],
        ];
    }
}
