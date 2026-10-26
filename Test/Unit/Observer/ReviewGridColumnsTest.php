<?php

declare(strict_types=1);

namespace Nebula\Theme\Test\Unit\Observer;

use Magento\Framework\Event\Observer;
use Magento\Store\Api\Data\StoreInterface;
use Magento\Store\Model\StoreManagerInterface;
use PHPUnit\Framework\TestCase;
use Nebula\Component\Model\Event\GridDataEvent;
use Nebula\Theme\Observer\ReviewGridColumns;

/**
 * Pins the computed Reviews columns: author_type (Customer/Administrator/Guest)
 * and visible_in (store view names from the addStoreData `stores` array).
 */
class ReviewGridColumnsTest extends TestCase
{
    /**
     * The loader dispatches with ['event' => $gridDataEvent]; Observer::getEvent()
     * returns that data key, so from the observer it IS the GridDataEvent.
     */
    private function observerFor(GridDataEvent $event): Observer
    {
        return new Observer(['event' => $event]);
    }

    public function testEnrichesReviewRowsWithTypeAndVisibility(): void
    {
        $store = $this->createStub(StoreInterface::class);
        $store->method('getName')->willReturn('Default Store View');
        $storeManager = $this->createMock(StoreManagerInterface::class);
        $storeManager->method('getStore')->with(1)->willReturn($store);

        $rows = [
            ['review_id' => 1, 'customer_id' => 42, 'store_id' => '1', 'stores' => ['1']],
            ['review_id' => 2, 'customer_id' => null, 'store_id' => '0', 'stores' => ['0']],
            ['review_id' => 3, 'customer_id' => null, 'store_id' => '1', 'stores' => ['1']],
        ];

        $event = new GridDataEvent('review_product', [], [], $rows, 3);
        $observer = $this->observerFor($event);

        (new ReviewGridColumns($storeManager))->execute($observer);

        $out = $event->getItems();
        $this->assertSame('customer', $out[0]['author_type']);
        $this->assertSame('Default Store View', $out[0]['visible_in']);
        $this->assertSame('administrator', $out[1]['author_type']);
        $this->assertSame('All Store Views', $out[1]['visible_in']);
        $this->assertSame('guest', $out[2]['author_type']);
    }

    public function testIgnoresNonReviewGrids(): void
    {
        $storeManager = $this->createMock(StoreManagerInterface::class);
        $storeManager->expects($this->never())->method('getStore');

        $event = new GridDataEvent('cms_page_listing', [], [], [['page_id' => 1]], 1);
        (new ReviewGridColumns($storeManager))->execute($this->observerFor($event));

        $this->assertArrayNotHasKey('author_type', $event->getItems()[0]);
    }
}
