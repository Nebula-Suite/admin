<?php

declare(strict_types=1);

namespace Nebula\Passkey\Test\Unit\Model\Config;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Exception\LocalizedException;
use Magento\Store\Model\Store;
use Magento\Store\Model\StoreManagerInterface;
use PHPUnit\Framework\TestCase;
use Nebula\Passkey\Model\Config\AdminRelyingParty;
use Nebula\Passkey\Model\Config\StorefrontRelyingParty;

/**
 * The relying party customers register against.
 *
 * Its whole reason to exist is that it is NOT the admin's. A credential is scoped to an rp id, and
 * an assertion is validated against it, so if the two areas shared one then a customer's
 * authenticator would satisfy an admin ceremony and the storefront would become a way into the
 * admin. They are separate here even on the ordinary single-domain install where both resolve to
 * the same host, because the property has to hold by construction rather than by coincidence of
 * configuration.
 *
 * The oracle is the config path each one reads and the base URL each one derives from, which is the
 * mechanism. Comparing two rendered hosts would pass on a single-domain install whatever the code
 * did.
 */
class StorefrontRelyingPartyTest extends TestCase
{
    /**
     * The control. With nothing configured the rp id is the store's own host, which is what every
     * single-domain install runs on.
     */
    public function testUsesTheStoreBaseUrlHostWhenNothingIsConfigured(): void
    {
        $this->assertSame(
            'www.example.com',
            $this->storefront(baseUrl: 'https://www.example.com/')->getId()
        );
    }

    public function testDropsThePortAndLowercasesTheHost(): void
    {
        $this->assertSame(
            'shop.test',
            $this->storefront(baseUrl: 'https://Shop.TEST:3000/')->getId()
        );
    }

    /**
     * The two areas must not read the same setting, or configuring one silently moves the other.
     * An install that widened its admin rp id to a parent domain would otherwise widen every
     * customer credential's scope at the same time, without anyone asking for that.
     */
    public function testTheTwoAreasReadDifferentConfigPaths(): void
    {
        $this->assertNotSame(
            AdminRelyingParty::XML_PATH_RP_ID,
            StorefrontRelyingParty::XML_PATH_RP_ID,
            'The storefront and the admin must not share a relying-party setting.'
        );
        $this->assertNotSame(
            AdminRelyingParty::XML_PATH_RP_NAME,
            StorefrontRelyingParty::XML_PATH_RP_NAME
        );
    }

    /**
     * Configuring the admin's rp id must not reach the storefront. Asserted by answering the admin
     * path and only the admin path, and requiring the storefront to ignore it.
     */
    public function testTheAdminOverrideDoesNotMoveTheStorefront(): void
    {
        $scopeConfig = $this->createStub(ScopeConfigInterface::class);
        $scopeConfig->method('getValue')->willReturnCallback(
            static fn (string $path) => $path === AdminRelyingParty::XML_PATH_RP_ID ? 'example.com' : null
        );

        $storefront = new StorefrontRelyingParty(
            $scopeConfig,
            $this->storeManager('https://www.example.com/', 'Example Store')
        );

        $this->assertSame('www.example.com', $storefront->getId());
    }

    public function testAcceptsAnOverrideThatIsAParentOfTheStoreHost(): void
    {
        $this->assertSame(
            'example.com',
            $this->storefront(baseUrl: 'https://www.example.com/', configured: 'example.com')->getId()
        );
    }

    public function testRejectsAnOverridePointingAtAnotherDomain(): void
    {
        $storefront = $this->storefront(baseUrl: 'https://www.example.com/', configured: 'attacker.test');

        $this->expectException(LocalizedException::class);
        $storefront->getId();
    }

    /**
     * The authenticator prompt is the last thing a customer reads before approving. It should say
     * the shop they think they are on, not the name of a Magento module, so the default is the
     * store name rather than a constant.
     */
    public function testNamesItselfAfterTheStore(): void
    {
        $this->assertSame(
            'Example Store',
            $this->storefront(baseUrl: 'https://www.example.com/', storeName: 'Example Store')->getName()
        );
    }

    /**
     * An install that never set a store name would otherwise show the customer an empty prompt.
     */
    public function testFallsBackWhenTheStoreHasNoName(): void
    {
        $this->assertSame(
            'Store Account',
            $this->storefront(baseUrl: 'https://www.example.com/', storeName: '  ')->getName()
        );
    }

    private function storefront(
        string $baseUrl,
        ?string $configured = null,
        string $storeName = 'Example Store'
    ): StorefrontRelyingParty {
        $scopeConfig = $this->createStub(ScopeConfigInterface::class);
        $scopeConfig->method('getValue')->willReturnCallback(
            static fn (string $path) => $path === StorefrontRelyingParty::XML_PATH_RP_ID ? $configured : null
        );

        return new StorefrontRelyingParty($scopeConfig, $this->storeManager($baseUrl, $storeName));
    }

    private function storeManager(string $baseUrl, string $storeName): StoreManagerInterface
    {
        $store = $this->createStub(Store::class);
        $store->method('getBaseUrl')->willReturn($baseUrl);
        $store->method('getName')->willReturn($storeName);

        $storeManager = $this->createStub(StoreManagerInterface::class);
        $storeManager->method('getStore')->willReturn($store);

        return $storeManager;
    }
}
