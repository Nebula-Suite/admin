<?php

declare(strict_types=1);

namespace Nebula\Theme\Test\Unit\Block;

use Magento\Sales\Model\Order;
use Magento\Sales\Model\Order\Config;
use Nebula\Theme\Block\OrderView;
use PHPUnit\Framework\TestCase;

class OrderCommentStatusTest extends TestCase
{
    public function testListsTheStatusesOfTheOrderState(): void
    {
        $statuses = ['processing' => 'Processing', 'fraud' => 'Suspected Fraud'];

        self::assertSame($statuses, $this->block('processing', $statuses)->getCommentStatuses());
    }

    public function testKeepsACurrentStatusTheStateDoesNotList(): void
    {
        $block = $this->block('picked', ['processing' => 'Processing']);

        self::assertSame(['picked' => 'Picked', 'processing' => 'Processing'], $block->getCommentStatuses());
    }

    /**
     * @param string $status the order's current status
     * @param array<string, string> $stateStatuses
     */
    private function block(string $status, array $stateStatuses): OrderView
    {
        $config = $this->createMock(Config::class);
        $config->method('getStateStatuses')->with(Order::STATE_PROCESSING)->willReturn($stateStatuses);
        $order = $this->createMock(Order::class);
        $order->method('getConfig')->willReturn($config);
        $order->method('getState')->willReturn(Order::STATE_PROCESSING);
        $order->method('getStatus')->willReturn($status);

        $block = $this->createPartialMock(OrderView::class, ['getOrder', 'getStatusLabel']);
        $block->method('getOrder')->willReturn($order);
        $block->method('getStatusLabel')->willReturn(ucfirst($status));

        return $block;
    }
}
