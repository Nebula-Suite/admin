<?php

declare(strict_types=1);

namespace Nebula\Theme\Test\Unit\Block;

use Magento\Framework\App\RequestInterface;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\Data\Form\FormKey;
use Magento\Framework\Pricing\PriceCurrencyInterface;
use Magento\Framework\TestFramework\Unit\Helper\ObjectManager as UnitObjectManagerHelper;
use Magento\Framework\View\Element\Template\Context;
use Magento\Sales\Api\InvoiceRepositoryInterface;
use Magento\Sales\Model\Order;
use Magento\Sales\Model\Order\Invoice;
use Magento\Sales\Model\Order\Payment;
use Nebula\Theme\Block\InvoiceView;
use PHPUnit\Framework\TestCase;

/**
 * Credit Memo and Capture only appear for online payment methods, which no seeded shop has,
 * so their true paths are proven here against core's own conditions.
 */
class InvoiceActionsTest extends TestCase
{
    /**
     * @param array<string, mixed> $invoiceState
     * @param array<string, mixed> $orderState
     * @param array<string, mixed> $paymentState
     * @param bool $allowed
     * @return InvoiceView
     */
    private function block(array $invoiceState, array $orderState, array $paymentState, bool $allowed = true): InvoiceView
    {
        $payment = $this->createStub(Payment::class);
        $payment->method('canRefund')->willReturn($paymentState['canRefund'] ?? false);
        $payment->method('canRefundPartialPerInvoice')->willReturn($paymentState['partial'] ?? false);
        $payment->method('getAmountPaid')->willReturn($paymentState['paid'] ?? 0.0);
        $payment->method('getAmountRefunded')->willReturn($paymentState['refunded'] ?? 0.0);

        $order = $this->createStub(Order::class);
        $order->method('getPayment')->willReturn($payment);
        $order->method('canCreditmemo')->willReturn($orderState['canCreditmemo'] ?? true);
        $order->method('canReviewPayment')->willReturn($orderState['review'] ?? false);
        $order->method('canFetchPaymentReviewUpdate')->willReturn(false);

        $invoice = $this->createStub(Invoice::class);
        $invoice->method('getOrder')->willReturn($order);
        $invoice->method('canCapture')->willReturn($invoiceState['canCapture'] ?? false);
        $invoice->method('canRefund')->willReturn($invoiceState['canRefund'] ?? false);
        $invoice->method('getIsUsedForRefund')->willReturn($invoiceState['used'] ?? false);

        $repository = $this->createStub(InvoiceRepositoryInterface::class);
        $repository->method('get')->willReturn($invoice);

        $request = $this->createStub(RequestInterface::class);
        $request->method('getParam')->willReturn('7');

        $context = $this->createStub(Context::class);
        $context->method('getRequest')->willReturn($request);

        $authorization = $this->createStub(AuthorizationInterface::class);
        $authorization->method('isAllowed')->willReturn($allowed);

        return (new UnitObjectManagerHelper($this))->getObject(InvoiceView::class, [
            'context' => $context,
            'invoiceRepository' => $repository,
            'formKey' => $this->createStub(FormKey::class),
            'authorization' => $authorization,
            'priceCurrency' => $this->createStub(PriceCurrencyInterface::class),
        ]);
    }

    public function testOnlineRefundableInvoiceOffersCreditMemo(): void
    {
        $this->assertTrue($this->block([], [], ['canRefund' => true])->canCreditMemo());
    }

    public function testPartialPerInvoiceRefundOffersCreditMemoWhileMoneyIsLeft(): void
    {
        $partial = ['partial' => true, 'paid' => 30.0, 'refunded' => 10.0];

        $this->assertTrue($this->block(['canRefund' => true], [], $partial)->canCreditMemo());
        $this->assertFalse(
            $this->block(['canRefund' => true], [], ['refunded' => 30.0] + $partial)->canCreditMemo()
        );
    }

    public function testOfflineOrAlreadyRefundedInvoiceHidesCreditMemo(): void
    {
        $this->assertFalse($this->block(['canRefund' => true], [], [])->canCreditMemo());
        $this->assertFalse($this->block(['used' => true], [], ['canRefund' => true])->canCreditMemo());
        $this->assertFalse($this->block([], ['canCreditmemo' => false], ['canRefund' => true])->canCreditMemo());
        $this->assertFalse($this->block([], [], ['canRefund' => true], false)->canCreditMemo());
    }

    public function testAuthorizedInvoiceOffersCapture(): void
    {
        $this->assertTrue($this->block(['canCapture' => true], [], [])->canCapture());
    }

    public function testCaptureWaitsOutPaymentReviewAndNeedsTheAclResource(): void
    {
        $this->assertFalse($this->block(['canCapture' => true], ['review' => true], [])->canCapture());
        $this->assertFalse($this->block(['canCapture' => true], [], [], false)->canCapture());
        $this->assertFalse($this->block([], [], [])->canCapture());
    }
}
