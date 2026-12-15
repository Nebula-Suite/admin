<?php

declare(strict_types=1);

namespace Nebula\Core\Test\Unit\ViewModel;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\UrlInterface;
use Magento\Store\Model\Store;
use Magento\Store\Model\StoreManagerInterface;
use PHPUnit\Framework\TestCase;
use Nebula\Core\ViewModel\AdminBranding;

/**
 * The contract that matters is the one an unconfigured install depends on: every getter has to say
 * "nothing configured" in a way the template can act on, rather than returning a plausible URL that
 * resolves to nothing. A guessed media URL renders a broken image on every install that never
 * touched these settings, which is a worse default than no feature at all.
 */
class AdminBrandingTest extends TestCase
{
    public function testAnUnconfiguredInstallGetsNullRatherThanAGuessedUrl(): void
    {
        $branding = $this->branding([]);

        $this->assertNull($branding->getLogoUrl());
        $this->assertNull($branding->getFaviconUrl());
        $this->assertFalse($branding->hasCustomBranding());
    }

    public function testAConfiguredLogoResolvesAgainstTheUploadDirectory(): void
    {
        $branding = $this->branding([AdminBranding::XML_PATH_LOGO => 'acme.png']);

        $this->assertSame('https://shop.test/media/nebula/admin/acme.png', $branding->getLogoUrl());
        $this->assertTrue($branding->hasCustomBranding());
    }

    public function testTheFaviconIsIndependentOfTheLogo(): void
    {
        $branding = $this->branding([AdminBranding::XML_PATH_FAVICON => 'tab.png']);

        $this->assertNull($branding->getLogoUrl());
        $this->assertSame('https://shop.test/media/nebula/admin/tab.png', $branding->getFaviconUrl());
    }

    public function testAnEmptyWordmarkKeepsTheDefault(): void
    {
        $this->assertSame('Nebula', $this->branding([])->getWordmark());
        $this->assertSame('Nebula', $this->branding([AdminBranding::XML_PATH_WORDMARK => '   '])->getWordmark());
    }

    public function testAConfiguredWordmarkIsUsedVerbatim(): void
    {
        $branding = $this->branding([AdminBranding::XML_PATH_WORDMARK => '  Acme Commerce  ']);

        $this->assertSame('Acme Commerce', $branding->getWordmark());
    }

    /**
     * A merchant who uploads through the config field gets a bare filename; one who types a path by
     * hand may include a leading slash. Both have to produce one slash, not two.
     */
    public function testALeadingSlashDoesNotDoubleUpInTheUrl(): void
    {
        $branding = $this->branding([AdminBranding::XML_PATH_LOGO => '/acme.png']);

        $this->assertSame('https://shop.test/media/nebula/admin/acme.png', $branding->getLogoUrl());
    }

    /**
     * @param array<string, string> $config
     */
    private function branding(array $config): AdminBranding
    {
        $scopeConfig = $this->createStub(ScopeConfigInterface::class);
        $scopeConfig->method('getValue')->willReturnCallback(
            static fn (string $path): ?string => $config[$path] ?? null
        );

        // Store rather than StoreInterface: getBaseUrl() is on the concrete class, which is why the
        // view model takes the manager and not a store. LoginBranding resolves its media base the
        // same way.
        $store = $this->createStub(Store::class);
        $store->method('getBaseUrl')->willReturn('https://shop.test/media/');

        $storeManager = $this->createStub(StoreManagerInterface::class);
        $storeManager->method('getStore')->willReturn($store);

        return new AdminBranding($scopeConfig, $storeManager);
    }
}
