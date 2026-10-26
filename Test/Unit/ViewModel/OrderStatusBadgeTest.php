<?php

declare(strict_types=1);

namespace Nebula\Theme\Test\Unit\ViewModel;

use Magento\Sales\Model\ResourceModel\Order\Status\Collection;
use Magento\Sales\Model\ResourceModel\Order\Status\CollectionFactory;
use Nebula\Theme\ViewModel\OrderStatusBadge;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class OrderStatusBadgeTest extends TestCase
{
    #[DataProvider('standardStatuses')]
    public function testStandardStatusesDoNotNeedStateAssignments(string $status, string $tone): void
    {
        $factory = $this->createMock(CollectionFactory::class);
        $factory->expects(self::never())->method('create');

        $badge = new OrderStatusBadge($factory);

        self::assertSame($tone, $badge->getTone($status));
        // A historic mismatch, or fraud assigned to processing, must not change
        // the meaning of the visible status label.
        self::assertSame($tone, $badge->getTone($status, 'processing'));
    }

    /** @return iterable<string, array{string, string}> */
    public static function standardStatuses(): iterable
    {
        yield 'new order' => ['pending', 'warning'];
        yield 'awaiting payment' => ['pending_payment', 'warning'];
        yield 'PayPal pending' => ['pending_paypal', 'warning'];
        yield 'processing' => ['processing', 'info'];
        yield 'complete' => ['complete', 'success'];
        yield 'closed' => ['closed', 'neutral'];
        yield 'canceled' => ['canceled', 'error'];
        yield 'on hold' => ['holded', 'warning'];
        yield 'payment review' => ['payment_review', 'warning'];
        yield 'suspected fraud' => ['fraud', 'error'];
        yield 'PayPal reversed' => ['paypal_reversed', 'error'];
        yield 'PayPal reversal canceled' => ['paypal_canceled_reversal', 'info'];
    }

    #[DataProvider('orderStates')]
    public function testRowStateResolvesCustomStatusesWithoutLoadingAssignments(string $state, string $tone): void
    {
        $factory = $this->createMock(CollectionFactory::class);
        $factory->expects(self::never())->method('create');

        self::assertSame($tone, (new OrderStatusBadge($factory))->getTone('merchant_status', $state));
    }

    /** @return iterable<string, array{string, string}> */
    public static function orderStates(): iterable
    {
        yield 'new' => ['new', 'warning'];
        yield 'pending payment' => ['pending_payment', 'warning'];
        yield 'processing' => ['processing', 'info'];
        yield 'complete' => ['complete', 'success'];
        yield 'closed' => ['closed', 'neutral'];
        yield 'canceled' => ['canceled', 'error'];
        yield 'on hold' => ['holded', 'warning'];
        yield 'payment review' => ['payment_review', 'warning'];
    }

    public function testCustomAssignmentsAreLoadedOnceAndConflictingTonesStayNeutral(): void
    {
        $collection = $this->createMock(Collection::class);
        $collection->expects(self::once())->method('joinStates')->willReturnSelf();
        $collection->expects(self::once())->method('getData')->willReturn([
            ['status' => 'packed', 'state' => 'processing'],
            ['status' => 'delivered', 'state' => 'complete'],
            ['status' => 'waiting', 'state' => 'new'],
            ['status' => 'waiting', 'state' => 'pending_payment'],
            ['status' => 'shared', 'state' => 'processing'],
            ['status' => 'shared', 'state' => 'complete'],
            ['status' => 'unassigned', 'state' => null],
            ['status' => 'extension', 'state' => 'extension_state'],
        ]);
        $factory = $this->createMock(CollectionFactory::class);
        $factory->expects(self::once())->method('create')->willReturn($collection);
        $badge = new OrderStatusBadge($factory);

        self::assertSame('info', $badge->getTone('packed'));
        self::assertSame('success', $badge->getTone('delivered'));
        self::assertSame('warning', $badge->getTone('waiting'));
        self::assertSame('neutral', $badge->getTone('shared'));
        self::assertSame('success', $badge->getTone('shared', 'complete'));
        self::assertSame('neutral', $badge->getTone('unassigned'));
        self::assertSame('neutral', $badge->getTone('extension'));
        self::assertSame('neutral', $badge->getTone('unknown'));
        self::assertSame('neutral', $badge->getTone(''));
        self::assertSame('info', $badge->getTone('packed'));
    }
}
