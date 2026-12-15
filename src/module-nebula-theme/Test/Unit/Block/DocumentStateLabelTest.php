<?php

declare(strict_types=1);

namespace Nebula\Theme\Test\Unit\Block;

use Magento\Framework\App\RequestInterface;
use Magento\Framework\Data\Form\FormKey;
use Magento\Framework\Pricing\PriceCurrencyInterface;
use Magento\Framework\TestFramework\Unit\Helper\ObjectManager as UnitObjectManagerHelper;
use Magento\Framework\View\Element\Template\Context;
use Magento\Sales\Api\CreditmemoRepositoryInterface;
use Magento\Sales\Api\Data\CreditmemoInterface;
use Magento\Sales\Api\Data\InvoiceInterface;
use Magento\Sales\Api\InvoiceRepositoryInterface;
use Magento\Sales\Model\Order\Creditmemo;
use Magento\Sales\Model\Order\Invoice;
use PHPUnit\Framework\TestCase;
use Nebula\Theme\Block\CreditmemoView;
use Nebula\Theme\Block\InvoiceView;

/**
 * The state column is an int in the schema and a string once it comes back
 * through the ORM, and `match` compares with ===. Every document therefore fell
 * to the default arm and rendered "Unknown". The strings are what the tests use.
 */
class DocumentStateLabelTest extends TestCase
{
    private function contextWithRequest(RequestInterface $request): Context
    {
        $context = $this->createMock(Context::class);
        $context->method('getRequest')->willReturn($request);

        return $context;
    }

    private function requestFor(string $param, int $id): RequestInterface
    {
        $request = $this->createMock(RequestInterface::class);
        $request->method('getParam')->with($param)->willReturn((string) $id);

        return $request;
    }

    private function invoiceBlockFor(string $state): InvoiceView
    {
        $invoice = $this->createMock(InvoiceInterface::class);
        $invoice->method('getState')->willReturn($state);

        $repository = $this->createMock(InvoiceRepositoryInterface::class);
        $repository->method('get')->with(7)->willReturn($invoice);

        return (new UnitObjectManagerHelper($this))->getObject(InvoiceView::class, [
            'context' => $this->contextWithRequest($this->requestFor('invoice_id', 7)),
            'invoiceRepository' => $repository,
            'formKey' => $this->createStub(FormKey::class),
            'priceCurrency' => $this->createStub(PriceCurrencyInterface::class),
        ]);
    }

    private function creditmemoBlockFor(string $state): CreditmemoView
    {
        $creditmemo = $this->createMock(CreditmemoInterface::class);
        $creditmemo->method('getState')->willReturn($state);

        $repository = $this->createMock(CreditmemoRepositoryInterface::class);
        $repository->method('get')->with(7)->willReturn($creditmemo);

        return (new UnitObjectManagerHelper($this))->getObject(CreditmemoView::class, [
            'context' => $this->contextWithRequest($this->requestFor('creditmemo_id', 7)),
            'creditmemoRepository' => $repository,
            'formKey' => $this->createStub(FormKey::class),
            'priceCurrency' => $this->createStub(PriceCurrencyInterface::class),
        ]);
    }

    public function testInvoiceStateStringResolvesToItsLabel(): void
    {
        $this->assertSame('Paid', $this->invoiceBlockFor((string) Invoice::STATE_PAID)->getStateLabel());
        $this->assertSame('Pending', $this->invoiceBlockFor((string) Invoice::STATE_OPEN)->getStateLabel());
        $this->assertSame('Canceled', $this->invoiceBlockFor((string) Invoice::STATE_CANCELED)->getStateLabel());
    }

    public function testInvoiceStateStringResolvesToItsChipTone(): void
    {
        $this->assertSame(
            'nebula-chip--ok',
            $this->invoiceBlockFor((string) Invoice::STATE_PAID)->getStateChipModifier()
        );
        $this->assertSame(
            'nebula-chip--warning',
            $this->invoiceBlockFor((string) Invoice::STATE_OPEN)->getStateChipModifier()
        );
        $this->assertSame(
            'nebula-chip--error',
            $this->invoiceBlockFor((string) Invoice::STATE_CANCELED)->getStateChipModifier()
        );
    }

    public function testCreditmemoStateStringResolvesToItsChipTone(): void
    {
        $this->assertSame(
            'nebula-chip--ok',
            $this->creditmemoBlockFor((string) Creditmemo::STATE_REFUNDED)->getStateChipModifier()
        );
        $this->assertSame(
            'nebula-chip--warning',
            $this->creditmemoBlockFor((string) Creditmemo::STATE_OPEN)->getStateChipModifier()
        );
    }

    public function testCreditmemoStateStringResolvesToItsLabel(): void
    {
        $this->assertSame(
            'Refunded',
            $this->creditmemoBlockFor((string) Creditmemo::STATE_REFUNDED)->getStateLabel()
        );
        $this->assertSame('Pending', $this->creditmemoBlockFor((string) Creditmemo::STATE_OPEN)->getStateLabel());
    }

    public function testAnUnmappedStateIsStillUnknown(): void
    {
        $this->assertSame('Unknown', $this->invoiceBlockFor('99')->getStateLabel());
    }
}
