<?php

declare(strict_types=1);

namespace Nebula\Theme\Test\Unit;

use Magento\Customer\Block\Adminhtml\Edit\OrderButton;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 * Create Order is a button on the `customer_form` UI component, and
 * `customer_index_edit.xml` removes that component outright — so core's control
 * rendered nowhere and nothing reported it (#139). Nebula declares its own in
 * `settings.buttons`.
 *
 * The route and the ACL are read back out of core's own button rather than
 * restated here, so a Magento release that moves either one fails this test
 * instead of leaving Nebula pointing at a route core no longer serves.
 */
class CustomerCreateOrderEntryPointTest extends TestCase
{
    private const ROUTE = 'sales/order_create/start';
    private const ACL = 'Magento_Sales::create';

    public function testCoreStillReachesTheOrderFlowByThisRouteAndGuardsItWithThisAcl(): void
    {
        $source = (string) file_get_contents((string) (new ReflectionClass(OrderButton::class))->getFileName());

        $this->assertStringContainsString(self::ROUTE, $source);
        $this->assertStringContainsString(self::ACL, $source);
    }

    public function testTheCustomerFormDeclaresTheEntryPointCoreDeclares(): void
    {
        $buttons = $this->definition()['settings']['buttons'] ?? [];

        $createOrder = null;
        foreach ($buttons as $button) {
            if (($button['url'] ?? '') === self::ROUTE) {
                $createOrder = $button;
                break;
            }
        }

        $this->assertIsArray(
            $createOrder,
            'The customer form declares no button reaching ' . self::ROUTE . '.'
        );
        $this->assertSame('Create Order', $createOrder['label']);
        $this->assertSame(self::ACL, $createOrder['acl'] ?? '');
        $this->assertSame(
            'customer_id',
            $createOrder['idParam'] ?? '',
            'The form identifies a customer as `id`; the order-create route reads `customer_id`.'
        );
        $this->assertSame(
            'existing',
            $createOrder['showWhen'] ?? 'existing',
            'There is no customer to create an order for until the record is saved.'
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function definition(): array
    {
        $path = dirname(__DIR__, 2) . '/view/adminhtml/form/customer_edit.json';
        $decoded = json_decode((string) file_get_contents($path), true);

        $this->assertIsArray($decoded, $path . ' is not readable JSON.');

        return $decoded;
    }
}
