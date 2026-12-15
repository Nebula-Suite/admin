<?php

declare(strict_types=1);

namespace Nebula\EmailTemplateEditor\Test\Unit\Model\Variables;

use PHPUnit\Framework\TestCase;
use Nebula\EmailTemplateEditor\Model\Variables\VariableProvider;

class VariableProviderTest extends TestCase
{
    private VariableProvider $provider;

    protected function setUp(): void
    {
        $this->provider = new VariableProvider();
    }

    /** @param array<int, array{code: string, label: string, group: string}> $vars */
    private function codes(array $vars): array
    {
        return array_column($vars, 'code');
    }

    public function testNullEntityOffersCommonStoreAndCustomerButNoOrderVars(): void
    {
        $codes = $this->codes($this->provider->forEntityType(null));

        self::assertContains('customer.name', $codes);
        self::assertContains('customer.email', $codes);
        self::assertContains('store_email', $codes);
        self::assertContains('store_phone', $codes);
        // The generic set never leaks order/booleans.
        self::assertNotContains('order.increment_id', $codes);
        self::assertNotContains('order_data.is_not_virtual', $codes);
    }

    public function testOrderEntityAddsOrderGroupIncludingTheBoolean(): void
    {
        $codes = $this->codes($this->provider->forEntityType('order'));

        self::assertContains('order.increment_id', $codes);
        self::assertContains('formattedBillingAddress', $codes);
        self::assertContains('payment_html', $codes);
        // The boolean the flagship order-confirmation starter's {{depend}} blocks
        // branch on MUST be offered so a condition can suggest it.
        self::assertContains('order_data.is_not_virtual', $codes);
        self::assertContains('order_data.email_customer_note', $codes);
        self::assertContains('order_data.frontend_status_label', $codes);
        // …and still carries the common store/customer baseline.
        self::assertContains('store_email', $codes);
        self::assertContains('customer.name', $codes);
    }

    public function testTheBooleanEntryHasAHumanLabelAndOrderGroup(): void
    {
        $entry = null;
        foreach ($this->provider->forEntityType('order') as $variable) {
            if ($variable['code'] === 'order_data.is_not_virtual') {
                $entry = $variable;
                break;
            }
        }

        self::assertNotNull($entry);
        self::assertSame('Order', $entry['group']);
        self::assertNotSame('', $entry['label']);
        self::assertNotSame('order_data.is_not_virtual', $entry['label']);
    }

    public function testInvoiceShipmentCreditmemoAddTheirOwnIncrementIdOnTopOfOrder(): void
    {
        self::assertContains('invoice.increment_id', $this->codes($this->provider->forEntityType('invoice')));
        self::assertContains('shipment.increment_id', $this->codes($this->provider->forEntityType('shipment')));
        self::assertContains('creditmemo.increment_id', $this->codes($this->provider->forEntityType('creditmemo')));

        // All three still carry the order boolean.
        self::assertContains('order_data.is_not_virtual', $this->codes($this->provider->forEntityType('invoice')));
        self::assertContains('order_data.is_not_virtual', $this->codes($this->provider->forEntityType('shipment')));
        self::assertContains('order_data.is_not_virtual', $this->codes($this->provider->forEntityType('creditmemo')));
    }

    public function testCustomerAccountNewOffersNameEmailAndBackUrl(): void
    {
        $codes = $this->codes($this->provider->forEntityType('customer_account_new'));

        self::assertContains('customer.name', $codes);
        self::assertContains('customer.email', $codes);
        self::assertContains('customer.firstname', $codes);
        self::assertContains('customer.lastname', $codes);
        self::assertContains('back_url', $codes);
        // No order graph on an account email.
        self::assertNotContains('order.increment_id', $codes);
    }

    public function testUnknownEntityFallsBackToTheCommonSetWithoutCrashing(): void
    {
        $codes = $this->codes($this->provider->forEntityType('something_unregistered'));

        self::assertContains('customer.name', $codes);
        self::assertContains('store_email', $codes);
        self::assertNotContains('order.increment_id', $codes);
    }

    public function testCodesAreUniqueForEveryEntityType(): void
    {
        foreach (['order', 'invoice', 'shipment', 'creditmemo', 'customer_account_new', null] as $entityType) {
            $codes = $this->codes($this->provider->forEntityType($entityType));
            self::assertSame(
                array_values(array_unique($codes)),
                $codes,
                sprintf('Duplicate codes for entity type "%s".', $entityType ?? 'null')
            );
        }
    }

    public function testEveryVariableHasNonEmptyCodeLabelGroup(): void
    {
        foreach (['order', null] as $entityType) {
            $vars = $this->provider->forEntityType($entityType);
            self::assertNotEmpty($vars);
            foreach ($vars as $variable) {
                self::assertArrayHasKey('code', $variable);
                self::assertArrayHasKey('label', $variable);
                self::assertArrayHasKey('group', $variable);
                self::assertNotSame('', $variable['code']);
                self::assertNotSame('', $variable['label']);
                self::assertNotSame('', $variable['group']);
            }
        }
    }
}
