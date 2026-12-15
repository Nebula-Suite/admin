<?php

declare(strict_types=1);

namespace Nebula\EmailTemplateEditor\Test\Unit\Model\EntityType;

use PHPUnit\Framework\TestCase;
use Nebula\EmailTemplateEditor\Model\EntityType\TemplateEntityTypes;

class TemplateEntityTypesTest extends TestCase
{
    private TemplateEntityTypes $entityTypes;

    protected function setUp(): void
    {
        $this->entityTypes = new TemplateEntityTypes();
    }

    /**
     * SECURITY INVARIANT: every entity type a template can resolve to (a MAP value)
     * MUST have an ACL entry, so a real-record preview/search of it is gated behind
     * the entity's own permission — not just Magento_Email::template. Adding a new
     * template->entity mapping without a matching ACL would silently expose real
     * customer/sales data; this test fails the moment that happens.
     */
    public function testEveryMappedEntityTypeHasAnAclGuard(): void
    {
        foreach (array_unique(array_values(TemplateEntityTypes::MAP)) as $entityType) {
            self::assertArrayHasKey(
                $entityType,
                TemplateEntityTypes::ACL,
                sprintf(
                    "Entity type '%s' has no ACL guard: a real-record preview would need only "
                    . 'Magento_Email::template. Add it to TemplateEntityTypes::ACL.',
                    $entityType
                )
            );
        }
    }

    /**
     * Pins every ACL id to the EXACT resource id core's acl.xml defines
     * (vendor/mage-os/module-sales/etc/acl.xml:14,34-36 for the sales trio,
     * module-customer/etc/acl.xml:13 for Magento_Customer::manage).
     * A mistyped id is not a harmless typo: Magento's ACL policy answers an
     * UNKNOWN resource with the role's all-allowed flag, so the real-record
     * gate silently degenerates to "full admin only" for every custom role
     * that was explicitly granted the entity — exactly what the menu-node id
     * `Magento_Sales::sales_shipment` (the ACL id is `Magento_Sales::shipment`)
     * did to shipment previews. Verify against core acl.xml before repinning.
     */
    public function testAclIdsAreTheExactResourceIdsCoreDefines(): void
    {
        self::assertSame(
            [
                'order' => 'Magento_Sales::sales_order',
                'invoice' => 'Magento_Sales::sales_invoice',
                'shipment' => 'Magento_Sales::shipment',
                'creditmemo' => 'Magento_Sales::sales_creditmemo',
                'customer_account_new' => 'Magento_Customer::manage',
                'customer_password_reset' => 'Magento_Customer::manage',
            ],
            TemplateEntityTypes::ACL
        );
    }

    public function testAclResourceReturnsTheGuardForAKnownEntityTypeAndNullOtherwise(): void
    {
        self::assertSame('Magento_Sales::sales_order', $this->entityTypes->aclResource('order'));
        self::assertSame('Magento_Customer::manage', $this->entityTypes->aclResource('customer_password_reset'));
        self::assertNull($this->entityTypes->aclResource('not-an-entity'));
    }

    public function testResolveMapsAKnownOrigCodeAndFallsBackToEmpty(): void
    {
        self::assertSame('order', $this->entityTypes->resolve('sales_email_order_template'));
        self::assertSame('customer_password_reset', $this->entityTypes->resolve('customer_password_forgot_email_template'));
        self::assertSame('', $this->entityTypes->resolve('unknown_template'));
        self::assertSame('', $this->entityTypes->resolve(null));
    }
}
