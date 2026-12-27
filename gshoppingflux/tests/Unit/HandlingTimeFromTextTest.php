<?php

namespace GShoppingFlux\Tests\Unit;

use Configuration;
use Currency;
use GShoppingFlux\Tests\ModuleTestCase;

/**
 * Covers the handling times read from the product's delivery time text
 * (GS_HANDLING_TIME_FROM_TEXT).
 */
class HandlingTimeFromTextTest extends ModuleTestCase
{
    /**
     * @dataProvider deliveryTimeTexts
     */
    public function testParseHandlingTimes($text, $expected)
    {
        $this->assertSame($expected, $this->callPrivate($this->makeModule(), 'parseHandlingTimes', [$text]));
    }

    public static function deliveryTimeTexts()
    {
        return [
            'within transit time' => ['Lieferzeit 1-3 Werktage', [0, 0]],
            '3-4' => ['geliefert in 3-4 Werktagen', [1, 1]],
            '4-5' => ['geliefert in 4-5 Werktagen', [2, 2]],
            '5-7' => ['Lieferzeit: 5-7 Werktage', [4, 4]],
            '7-10' => ['geliefert in 7-10 Werktagen', [6, 7]],
            '7-12' => ['Lieferzeit 7-12 Werktage', [6, 9]],
            'longest of several' => ['Lieferzeit 1-3 Werktage, 40x60 und 50x70 ca. 1 Woche', [4, 4]],
            'longest comes first' => ['ca. 1 Woche, sonst 1-3 Werktage', [4, 4]],
            'single day count' => ['Lieferzeit 5 Werktage', [2, 2]],
            'one day' => ['Lieferzeit 1 Werktag', [0, 0]],
            'weeks' => ['Lieferzeit 2 Wochen', [9, 11]],
            'week range' => ['Lieferzeit 1-2 Wochen', [4, 11]],
            'bis' => ['geliefert in 7 bis 10 Werktagen', [6, 7]],
            'bis with weeks' => ['Lieferzeit 2 bis 3 Wochen', [9, 18]],
            'spaces around the dash' => ['geliefert in  7 - 10 Werktagen', [6, 7]],
            'en dash' => ['Lieferzeit 7–10 Werktage', [6, 7]],
            'lower case' => ['lieferzeit 5-7 werktage', [4, 4]],
            'calendar days' => ['geliefert in 10 bis 14 Tagen', null],
            'no number' => ['Lieferzeit auf Anfrage', null],
            'empty' => ['', null],
        ];
    }

    private function handlingXml(array $product, array $conf = [])
    {
        Configuration::$values = [
            'PS_LABEL_DELIVERY_TIME_AVAILABLE' => [1 => 'Lieferzeit 1-3 Werktage', 2 => 'Delivery soon'],
            'PS_LABEL_DELIVERY_TIME_OOSBOA' => [1 => 'Lieferzeit 2 Wochen', 2 => 'Delivery later'],
        ];
        $module = $this->makeModule();
        $module = $this->makeModule(['module_conf' => array_merge($module->getConfigFieldsValues(1), [
            'handling_time_from_text' => 1,
            'min_handling_time' => '2',
            'max_handling_time' => '3',
        ], $conf)]);
        $product += ['id_product' => 7, 'quantity' => 0, 'delivery_in_stock' => '', 'delivery_out_stock' => ''];

        return $this->callPrivate($module, 'buildAdditionalAttributesXml', [$product, new Currency(), 1, 1, false, []]);
    }

    private function expectedXml($min, $max)
    {
        return '<g:min_handling_time>' . $min . '</g:min_handling_time>' . "\n"
            . '<g:max_handling_time>' . $max . '</g:max_handling_time>' . "\n";
    }

    public function testShopDefaultTextFollowsTheStock()
    {
        $this->assertSame($this->expectedXml(0, 0), $this->handlingXml(['additional_delivery_times' => '1', 'quantity' => 1]));
        $this->assertSame($this->expectedXml(9, 11), $this->handlingXml(['additional_delivery_times' => '1', 'quantity' => 0]));
    }

    public function testProductTextFollowsTheStock()
    {
        $product = [
            'additional_delivery_times' => '2',
            'delivery_in_stock' => 'geliefert in 3-4 Werktagen',
            'delivery_out_stock' => 'geliefert in 7-10 Werktagen',
        ];

        $this->assertSame($this->expectedXml(1, 1), $this->handlingXml(['quantity' => 1] + $product));
        $this->assertSame($this->expectedXml(6, 7), $this->handlingXml(['quantity' => 0] + $product));
    }

    public function testShopDefaultTextIgnoresTheProductTexts()
    {
        $this->assertSame($this->expectedXml(0, 0), $this->handlingXml(['additional_delivery_times' => '1', 'quantity' => 1, 'delivery_in_stock' => 'geliefert in 7-10 Werktagen']));
    }

    public function testShopDefaultTextIsNotUsedForRequiredCustomization()
    {
        $product = ['customizable' => '2', 'delivery_out_stock' => 'geliefert in 7-10 Werktagen'];

        $this->assertSame($this->expectedXml(2, 3), $this->handlingXml(['additional_delivery_times' => '1'] + $product));
        $this->assertSame($this->expectedXml(6, 7), $this->handlingXml(['additional_delivery_times' => '2'] + $product));
        $this->assertSame($this->expectedXml(0, 0), $this->handlingXml(['additional_delivery_times' => '1', 'quantity' => 1, 'customizable' => '1']), 'optional customization');
    }

    public function testFallsBackToTheGlobalTimes()
    {
        $unreadable = ['additional_delivery_times' => '2', 'delivery_out_stock' => 'auf Anfrage'];

        $this->assertSame($this->expectedXml(2, 3), $this->handlingXml($unreadable), 'unreadable text');
        $this->assertSame($this->expectedXml(2, 3), $this->handlingXml(['additional_delivery_times' => '0']), 'no text');
        $this->assertSame($this->expectedXml(2, 3), $this->handlingXml([]), 'PrestaShop version without delivery time texts');
        $this->assertSame('', $this->handlingXml($unreadable, ['min_handling_time' => '', 'max_handling_time' => '']));
    }

    public function testOptionIsOffByDefault()
    {
        $this->assertSame(0, $this->makeModule()->getConfigFieldsValues(1)['handling_time_from_text']);

        $product = ['additional_delivery_times' => '2', 'delivery_out_stock' => 'geliefert in 7-10 Werktagen'];
        $this->assertSame($this->expectedXml(2, 3), $this->handlingXml($product, ['handling_time_from_text' => 0]));
    }

    public function testOptionIsSaved()
    {
        $module = $this->makeModule();
        foreach (['1' => 1, '0' => 0] as $submitted => $expected) {
            $_POST = ['handling_time_from_text' => (string) $submitted];
            $this->callPrivate($module, 'saveAdditionalAttributesOptions', [1, 1]);

            $this->assertSame((string) $expected, Configuration::$values['GS_HANDLING_TIME_FROM_TEXT']);
            $this->assertSame($expected, $module->getConfigFieldsValues(1)['handling_time_from_text']);
        }
    }
}
