<?php

declare(strict_types=1);

namespace Nebula\Passkey\Test\Unit\Model\Config;

use Magento\Backend\Model\UrlInterface as BackendUrl;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Exception\LocalizedException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Nebula\Passkey\Model\Config\AdminRelyingParty;

/**
 * Where the relying-party identifier comes from.
 *
 * Every generator and verifier used to compute it from `Host`, which is a request header. That
 * decides the scope a credential is registered under and the origin an assertion is checked
 * against, so a verifier was validating the request against a value the request supplied.
 *
 * The oracle here is the string handed to the WebAuthn ceremony, which is the mechanism. A test
 * that registered and then asserted a credential would observe the symptom, and would pass
 * against a spoofed host because both halves of it would be spoofed the same way.
 */
class AdminRelyingPartyTest extends TestCase
{
    /**
     * The control. With no override configured the rp id is the admin base URL's host, which is
     * what almost every install runs, and a change that broke it would otherwise look like a
     * change that only affected the override path.
     */
    public function testUsesTheAdminBaseUrlHostWhenNothingIsConfigured(): void
    {
        $rp = $this->relyingParty(baseUrl: 'https://admin.example.com/', configured: null);

        $this->assertSame('admin.example.com', $rp->getId());
    }

    /**
     * The port has to go: `example.com:8443` is not a registrable domain and no browser accepts it
     * as an rp id. A developer install on a port is the common case that would hit this.
     */
    public function testDropsThePortFromTheHost(): void
    {
        $rp = $this->relyingParty(baseUrl: 'https://nebula.test:8443/admin/', configured: null);

        $this->assertSame('nebula.test', $rp->getId());
    }

    public function testLowercasesTheHost(): void
    {
        $rp = $this->relyingParty(baseUrl: 'https://Admin.Example.COM/', configured: null);

        $this->assertSame('admin.example.com', $rp->getId());
    }

    /**
     * The reason the override exists: an admin on a subdomain whose passkey should also work on
     * the parent domain. This is the only widening WebAuthn permits.
     */
    public function testAcceptsAnOverrideThatIsAParentOfTheAdminHost(): void
    {
        $rp = $this->relyingParty(baseUrl: 'https://admin.example.com/', configured: 'example.com');

        $this->assertSame('example.com', $rp->getId());
    }

    public function testAcceptsAnOverrideEqualToTheAdminHost(): void
    {
        $rp = $this->relyingParty(baseUrl: 'https://example.com/', configured: 'example.com');

        $this->assertSame('example.com', $rp->getId());
    }

    /**
     * A plain `str_ends_with($host, $configured)` passes `evil-example.com` off as a parent of
     * `example.com`, because the string does end that way. Anchoring on the dot is the difference,
     * and this case is what a mutation that removes the dot fails on. Nothing else here does.
     */
    #[DataProvider('rejectedOverrides')]
    public function testRejectsAnOverrideThatIsNotTheAdminHostOrAParentOfIt(
        string $baseUrl,
        string $configured
    ): void {
        $rp = $this->relyingParty(baseUrl: $baseUrl, configured: $configured);

        $this->expectException(LocalizedException::class);
        $rp->getId();
    }

    /**
     * @return array<string, array{0: string, 1: string}>
     */
    public static function rejectedOverrides(): array
    {
        return [
            'a different domain entirely' => ['https://admin.example.com/', 'attacker.test'],
            'a suffix that is not a parent' => ['https://evil-example.com/', 'example.com'],
            'a child rather than a parent' => ['https://example.com/', 'admin.example.com'],
            'a public suffix the host merely ends with' => ['https://notexample.com/', 'example.com'],
        ];
    }

    /**
     * Refusing beats guessing. An install whose admin base URL cannot be parsed has a
     * configuration problem, and running a ceremony against `localhost` (which is what the old
     * code fell back to) would register credentials nobody could ever assert with.
     */
    public function testRefusesToGuessWhenTheAdminBaseUrlHasNoHost(): void
    {
        $rp = $this->relyingParty(baseUrl: 'not a url', configured: null);

        $this->expectException(LocalizedException::class);
        $rp->getId();
    }

    public function testFallsBackToADefaultRelyingPartyName(): void
    {
        $rp = $this->relyingParty(baseUrl: 'https://example.com/', configured: null);

        $this->assertSame('Nebula Admin', $rp->getName());
    }

    public function testUsesTheConfiguredRelyingPartyName(): void
    {
        $rp = $this->relyingParty(
            baseUrl: 'https://example.com/',
            configured: null,
            configuredName: '  Example Store Admin  '
        );

        $this->assertSame('Example Store Admin', $rp->getName());
    }

    /**
     * A blank field is how an operator clears the override, and `trim()` is what turns a field
     * holding only whitespace back into "unset". Without this a stray space would pin the rp id
     * to the empty string and every ceremony would fail.
     */
    public function testTreatsAWhitespaceOnlyOverrideAsUnset(): void
    {
        $rp = $this->relyingParty(baseUrl: 'https://admin.example.com/', configured: '   ');

        $this->assertSame('admin.example.com', $rp->getId());
    }

    private function relyingParty(
        string $baseUrl,
        ?string $configured,
        ?string $configuredName = null
    ): AdminRelyingParty {
        $scopeConfig = $this->createStub(ScopeConfigInterface::class);
        $scopeConfig->method('getValue')->willReturnCallback(
            static fn (string $path) => match ($path) {
                AdminRelyingParty::XML_PATH_RP_ID => $configured,
                AdminRelyingParty::XML_PATH_RP_NAME => $configuredName,
                default => null,
            }
        );

        $backendUrl = $this->createStub(BackendUrl::class);
        $backendUrl->method('getBaseUrl')->willReturn($baseUrl);

        return new AdminRelyingParty($scopeConfig, $backendUrl);
    }
}
