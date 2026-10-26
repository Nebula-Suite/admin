<?php

declare(strict_types=1);

namespace Nebula\Theme\Test\Unit\Model\DashboardAction;

use Magento\Backend\Model\UrlInterface;
use Magento\Framework\Module\Manager as ModuleManager;
use Magento\Review\Model\ResourceModel\Review\Collection;
use Magento\Review\Model\ResourceModel\Review\CollectionFactory;
use PHPUnit\Framework\TestCase;
use Nebula\Theme\Model\DashboardAction\PendingReviewsAction;

class PendingReviewsActionTest extends TestCase
{
    public function testAnInstallWithReviewDisabledGetsNoCardAndNoQuery(): void
    {
        $factory = $this->createMock(CollectionFactory::class);
        $factory->expects(self::never())->method('create');
        $url = $this->createMock(UrlInterface::class);
        $modules = $this->createMock(ModuleManager::class);
        $modules->method('isEnabled')->with('Magento_Review')->willReturn(false);

        self::assertSame([], (new PendingReviewsAction($factory, $url, $modules))->getActions());
    }

    public function testAPendingQueueBecomesADashboardCard(): void
    {
        $collection = $this->createMock(Collection::class);
        $collection->method('addStatusFilter')->willReturnSelf();
        $collection->method('getSize')->willReturn(2);
        $factory = $this->createMock(CollectionFactory::class);
        $factory->method('create')->willReturn($collection);
        $url = $this->createMock(UrlInterface::class);
        $url->method('getUrl')->with('review/product/pending')->willReturn('https://admin.test/review/product/pending');
        $modules = $this->createMock(ModuleManager::class);
        $modules->method('isEnabled')->willReturn(true);

        $actions = (new PendingReviewsAction($factory, $url, $modules))->getActions();

        self::assertCount(1, $actions);
        self::assertSame(2, $actions[0]['count']);
        self::assertSame('https://admin.test/review/product/pending', $actions[0]['url']);
    }
}
