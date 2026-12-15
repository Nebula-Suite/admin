<?php

declare(strict_types=1);

namespace Nebula\Theme\Test\Unit\Plugin\Bundle;

use Magento\Bundle\Model\ResourceModel\Option\Collection;
use Magento\Framework\DataObject;
use Magento\Store\Model\Store;
use Magento\Store\Model\StoreManagerInterface;
use Nebula\Theme\Model\Bundle\OptionContent;
use Nebula\Theme\Plugin\Bundle\AddOptionContent;
use PHPUnit\Framework\TestCase;

/**
 * `getItems()` calls `load()`, which runs this plugin again through the interceptor. The plugin has to survive
 * that and still read once per collection.
 */
class AddOptionContentTest extends TestCase
{
    public function testReentryThroughGetItemsReadsOnceAndFillsEveryOption(): void
    {
        $options = [new DataObject(['option_id' => 7]), new DataObject(['option_id' => 8])];
        $content = $this->createMock(OptionContent::class);
        $content->expects(self::once())->method('read')->with([7, 8], 1)->willReturn([
            7 => ['description' => 'Pick', 'own_description' => 'Pick', 'default_description' => 'Pick', 'image' => 'a.jpg', 'image_url' => 'https://s/media/a.jpg', 'view' => 'rows'],
        ]);
        $store = $this->createStub(Store::class);
        $store->method('getId')->willReturn(1);
        $stores = $this->createStub(StoreManagerInterface::class);
        $stores->method('getStore')->willReturn($store);
        $plugin = new AddOptionContent($content, $stores);

        $collection = $this->getMockBuilder(Collection::class)->disableOriginalConstructor()->onlyMethods(['getItems'])->getMock();
        $depth = 0;
        $collection->method('getItems')->willReturnCallback(function () use (&$depth, $plugin, $collection, $options) {
            if (++$depth > 20) {
                self::fail('afterLoad re-entered itself without end');
            }
            $plugin->afterLoad($collection, $collection);
            return $options;
        });

        $plugin->afterLoad($collection, $collection);

        self::assertSame('Pick', $options[0]->getData('nebula_description'));
        self::assertSame('https://s/media/a.jpg', $options[0]->getData('nebula_image_url'));
        self::assertSame('rows', $options[0]->getData('nebula_view'));
        self::assertSame('', $options[1]->getData('nebula_description'));
        self::assertSame('', $options[1]->getData('nebula_view'), 'No stored view reads as auto.');
    }
}
