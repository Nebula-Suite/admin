<?php

declare(strict_types=1);

namespace Nebula\LandingPage\Test\Unit\Model;

use PHPUnit\Framework\TestCase;
use Nebula\LandingPage\Model\StructuredData;

class StructuredDataTest extends TestCase
{
    public function testBreadcrumbPositionsFollowTheTrail(): void
    {
        $graph = (new StructuredData())->breadcrumbs([
            ['name' => 'Home', 'url' => 'https://shop.test/'],
            ['name' => 'Sale', 'url' => 'https://shop.test/sale'],
            ['name' => 'Shoes', 'url' => 'https://shop.test/shoes'],
        ]);

        self::assertSame('BreadcrumbList', $graph['@type']);
        self::assertSame([1, 2, 3], array_column($graph['itemListElement'], 'position'));
        self::assertSame('https://shop.test/shoes', $graph['itemListElement'][2]['item']);
    }

    public function testNoProductsMeansNoItemList(): void
    {
        self::assertNull((new StructuredData())->itemList('Shoes', []));
    }

    public function testItemListKeepsTheOrderShown(): void
    {
        $graph = (new StructuredData())->itemList('Shoes', [
            ['name' => 'B', 'url' => 'https://shop.test/b.html'],
            ['name' => 'A', 'url' => 'https://shop.test/a.html'],
        ]);

        self::assertSame(2, $graph['numberOfItems']);
        self::assertSame(['B', 'A'], array_column($graph['itemListElement'], 'name'));
        self::assertSame([1, 2], array_column($graph['itemListElement'], 'position'));
    }

    /**
     * A product name is merchant text printed inside a script element.
     */
    public function testJsonCannotCloseTheScriptElement(): void
    {
        $data = new StructuredData();
        $json = $data->toJson([$data->itemList('x', [['name' => '</script><b>', 'url' => 'https://shop.test/']])]);

        self::assertStringNotContainsString('<', $json);
        self::assertSame('</script><b>', json_decode($json, true)['itemListElement'][0]['name']);
    }

    public function testNullGraphsAreDropped(): void
    {
        $data = new StructuredData();
        $crumbs = $data->breadcrumbs([['name' => 'Home', 'url' => 'https://shop.test/']]);

        self::assertSame('BreadcrumbList', json_decode($data->toJson([$crumbs, null]), true)['@type']);
        self::assertSame('', $data->toJson([null]));
    }
}
