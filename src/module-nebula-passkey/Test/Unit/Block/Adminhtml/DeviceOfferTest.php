<?php

declare(strict_types=1);

namespace Nebula\Passkey\Test\Unit\Block\Adminhtml;

use Magento\Backend\Block\Template\Context;
use Magento\Backend\Model\Auth\Session as BackendAuthSession;
use Magento\Directory\Helper\Data as DirectoryHelper;
use Magento\Framework\App\Request\Http as HttpRequest;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\Json\Helper\Data as JsonHelper;
use Magento\Framework\TestFramework\Unit\Helper\ObjectManager as UnitObjectManagerHelper;
use Nebula\Passkey\Block\Adminhtml\DeviceOffer;
use Nebula\Passkey\Controller\Adminhtml\Passkey\Index as PasskeysPage;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class DeviceOfferTest extends TestCase
{
    private function block(bool $isLoggedIn, bool $isAllowed, string $route = 'adminhtml'): DeviceOffer
    {
        $request = $this->createStub(HttpRequest::class);
        $request->method('getRouteName')->willReturn($route);

        $authorization = $this->createStub(AuthorizationInterface::class);
        $authorization->method('isAllowed')->willReturnCallback(
            static fn (string $resource): bool => $isAllowed && $resource === PasskeysPage::ADMIN_RESOURCE
        );

        $context = $this->createStub(Context::class);
        $context->method('getRequest')->willReturn($request);
        $context->method('getAuthorization')->willReturn($authorization);

        $session = $this->createStub(BackendAuthSession::class);
        $session->method('isLoggedIn')->willReturn($isLoggedIn);

        // The parent block takes these two from the object manager.
        (new UnitObjectManagerHelper($this))->prepareObjectManager([
            [JsonHelper::class, $this->createStub(JsonHelper::class)],
            [DirectoryHelper::class, $this->createStub(DirectoryHelper::class)],
        ]);

        return new DeviceOffer($context, $session);
    }

    public function testItRendersForAnAdministratorWhoMayManagePasskeys(): void
    {
        self::assertTrue($this->block(true, true)->shouldRender());
    }

    public function testItIsSilentWithoutThePasskeyPermission(): void
    {
        self::assertFalse($this->block(true, false)->shouldRender());
    }

    public function testItIsSilentWhenSignedOut(): void
    {
        self::assertFalse($this->block(false, true)->shouldRender());
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function silentRoutes(): array
    {
        return ['the passkey pages' => ['nebulapasskey'], 'the two-factor pages' => ['tfa']];
    }

    #[DataProvider('silentRoutes')]
    public function testItIsSilentOnSignInAndPasskeyPages(string $route): void
    {
        self::assertFalse($this->block(true, true, $route)->shouldRender());
    }
}
