<?php

declare(strict_types=1);

namespace Nebula\EmailTemplateEditor\Test\Unit\Model\Vars\Builder;

use Magento\Payment\Helper\Data as PaymentHelper;
use Magento\Sales\Api\OrderRepositoryInterface;
use Magento\Sales\Model\Order;
use Magento\Sales\Model\Order\StatusLabel;
use Magento\Store\Model\StoreManagerInterface;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Nebula\EmailTemplateEditor\Model\Record\IncrementIdResolver;
use Nebula\EmailTemplateEditor\Model\Vars\Builder\OrderVarBuilder;

class OrderVarBuilderTest extends TestCase
{
    private OrderRepositoryInterface&MockObject $orderRepository;
    private StoreManagerInterface&MockObject $storeManager;
    private PaymentHelper&MockObject $paymentHelper;
    private StatusLabel&MockObject $statusLabel;
    private IncrementIdResolver&MockObject $incrementIdResolver;
    private LoggerInterface&MockObject $logger;
    private OrderVarBuilder $builder;

    protected function setUp(): void
    {
        $this->orderRepository = $this->createMock(OrderRepositoryInterface::class);
        $this->storeManager = $this->createMock(StoreManagerInterface::class);
        $this->paymentHelper = $this->createMock(PaymentHelper::class);
        $this->statusLabel = $this->createMock(StatusLabel::class);
        $this->incrementIdResolver = $this->createMock(IncrementIdResolver::class);
        $this->logger = $this->createMock(LoggerInterface::class);

        // The builder resolves the record field (an increment_id) to an entity_id
        // before loading; here a numeric input resolves to itself, a non-numeric
        // one to 0 (not found). See IncrementIdResolverTest for the real logic.
        $this->incrementIdResolver->method('resolve')
            ->willReturnCallback(static fn (string $type, string $id, int $storeId): int => ctype_digit($id) ? (int) $id : 0);

        $this->builder = new OrderVarBuilder(
            $this->orderRepository,
            $this->storeManager,
            $this->paymentHelper,
            $this->statusLabel,
            $this->incrementIdResolver,
            $this->logger
        );
    }

    public function testBuildReturnsTheOrderUnderTheOrderKey(): void
    {
        $order = $this->createMock(Order::class);
        $order->method('getEntityId')->willReturn(42);
        $order->method('getBillingAddress')->willReturn(null);
        $order->method('getShippingAddress')->willReturn(null);
        $order->method('getPayment')->willReturn(null);
        $order->method('getIsVirtual')->willReturn(false);
        $order->method('getData')->with('customer_note_notify')->willReturn(0);
        $order->method('getStatus')->willReturn('processing');
        $order->method('getCustomerFirstname')->willReturn('Jane');
        $order->method('getCustomerLastname')->willReturn('Doe');

        $this->orderRepository->expects(self::once())
            ->method('get')
            ->with(42)
            ->willReturn($order);

        $this->statusLabel->method('getStatusFrontendLabel')->willReturn('Processing');
        $this->storeManager->method('getStore')->willReturn(null);

        $result = $this->builder->build('42', 1);

        self::assertArrayHasKey('order', $result);
        self::assertSame($order, $result['order']);
        self::assertSame(42, $result['order_id']);
        self::assertSame('', $result['payment_html']);
        self::assertIsArray($result['order_data']);
        self::assertSame('Jane Doe', $result['order_data']['customer_name']);
        self::assertTrue($result['order_data']['is_not_virtual']);
        self::assertSame('Processing', $result['order_data']['frontend_status_label']);
    }

    public function testBuildDoesNotCallPaymentHelperWhenOrderHasNoPayment(): void
    {
        $order = $this->createMock(Order::class);
        $order->method('getPayment')->willReturn(null);
        $order->method('getData')->willReturn(0);
        $order->method('getCustomerFirstname')->willReturn(null);

        $this->orderRepository->method('get')->willReturn($order);
        $this->paymentHelper->expects(self::never())->method('getInfoBlockHtml');

        $this->builder->build('7', 1);
    }

    public function testBuildLabelsAGuestOrderWhenThereIsNoCustomerFirstname(): void
    {
        $order = $this->createMock(Order::class);
        $order->method('getPayment')->willReturn(null);
        $order->method('getData')->willReturn(0);
        $order->method('getCustomerFirstname')->willReturn(null);

        $this->orderRepository->method('get')->willReturn($order);

        $result = $this->builder->build('7', 1);

        self::assertSame('Guest', $result['order_data']['customer_name']);
    }

    public function testBuildReturnsEmptyArrayAndLogsWhenOrderCannotBeLoaded(): void
    {
        $this->orderRepository->method('get')
            ->willThrowException(new \RuntimeException('No such entity.'));

        $this->logger->expects(self::once())->method('notice');

        $result = $this->builder->build('does-not-exist', 1);

        self::assertSame([], $result);
    }
}
