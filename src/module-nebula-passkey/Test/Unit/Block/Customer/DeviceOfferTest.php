<?php

declare(strict_types=1);

namespace Nebula\Passkey\Test\Unit\Block\Customer;

use Magento\Customer\Model\Session as CustomerSession;
use Magento\Framework\App\Request\Http as HttpRequest;
use Magento\Framework\View\Element\Template\Context;
use Nebula\Passkey\Block\Customer\DeviceOffer;
use PHPUnit\Framework\TestCase;

class DeviceOfferTest extends TestCase
{
    private function block(int $customerId, string $route = 'customer'): DeviceOffer
    {
        $request = $this->createStub(HttpRequest::class);
        $request->method('getRouteName')->willReturn($route);

        $context = $this->createStub(Context::class);
        $context->method('getRequest')->willReturn($request);

        $session = $this->createStub(CustomerSession::class);
        $session->method('getCustomerId')->willReturn($customerId);

        return new DeviceOffer($context, $session);
    }

    public function testItRendersForASignedInCustomer(): void
    {
        $block = $this->block(42);

        self::assertTrue($block->shouldRender());
        self::assertSame(42, $block->getAccountId());
    }

    public function testItIsSilentForAGuest(): void
    {
        self::assertFalse($this->block(0)->shouldRender());
    }

    public function testItIsSilentOnThePasskeyPages(): void
    {
        self::assertFalse($this->block(42, 'nebulapasskey')->shouldRender());
    }
}
