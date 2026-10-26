<?php

declare(strict_types=1);

namespace Nebula\Theme\Test\Unit\Plugin\Catalog;

use Magento\Catalog\Model\Product;
use Magento\CatalogUrlRewrite\Model\Product\CurrentUrlRewritesRegenerator;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\App\Request\Http;
use Nebula\Theme\Model\Product\UrlKeyRedirectConfig;
use Nebula\Theme\Plugin\Catalog\ApplyPostedUrlKeyRedirect;
use PHPUnit\Framework\TestCase;

/**
 * The product form's "Create Permanent Redirect for old URL" box decides whether a rename keeps a 301.
 *
 * Core's CurrentUrlRewritesRegenerator::generate() (2.4.9, lines 136-142) overwrites the product's
 * `save_rewrites_history` with the store setting, so in core the posted box decides nothing. The regenerator
 * reads that setting through UrlKeyRedirectConfig, which answers with the posted choice while this product's
 * rewrites are generated and with the store setting otherwise.
 */
class ApplyPostedUrlKeyRedirectTest extends TestCase
{
    private const PATH = 'catalog/seo/save_rewrites_history';

    /** @var array<string, mixed> */
    private array $post = [];

    private int $idParam = 3;

    private UrlKeyRedirectConfig $config;

    protected function setUp(): void
    {
        $store = $this->createStub(ScopeConfigInterface::class);
        $store->method('isSetFlag')->willReturnCallback(static fn (string $path) => $path === self::PATH);
        $this->config = new UrlKeyRedirectConfig($store);
    }

    /**
     * The setting as the regenerator reads it while generating product 3's rewrites.
     *
     * @return bool
     */
    private function seenDuringGenerate(): bool
    {
        $request = $this->createStub(Http::class);
        $request->method('getPost')->willReturnCallback(fn (string $key) => $this->post[$key] ?? null);
        $request->method('getParam')->willReturnCallback(fn (string $key) => $key === 'id' ? (string) $this->idParam : null);

        $product = $this->createStub(Product::class);
        $product->method('getId')->willReturn(3);

        $seen = null;
        (new ApplyPostedUrlKeyRedirect($request, $this->config))->aroundGenerate(
            $this->createStub(CurrentUrlRewritesRegenerator::class),
            function () use (&$seen): array {
                $seen = $this->config->isSetFlag(self::PATH, 'store', 1);

                return [];
            },
            1,
            $product,
            $this->createStub(\Magento\CatalogUrlRewrite\Model\ObjectRegistry::class)
        );

        return (bool) $seen;
    }

    public function testAnUntickedBoxKeepsNoHistoryWhereTheStoreWould(): void
    {
        $this->post = ['product' => ['url_key_create_redirect' => '']];

        self::assertFalse($this->seenDuringGenerate());
    }

    public function testATickedBoxKeepsHistoryWhereTheStoreWouldNot(): void
    {
        $store = $this->createStub(ScopeConfigInterface::class);
        $store->method('isSetFlag')->willReturn(false);
        $this->config = new UrlKeyRedirectConfig($store);
        $this->post = ['product' => ['url_key_create_redirect' => 'old-key']];

        self::assertTrue($this->seenDuringGenerate());
    }

    public function testNothingPostedFallsBackToTheStoreSetting(): void
    {
        $this->post = ['product' => ['name' => 'Bag']];

        self::assertTrue($this->seenDuringGenerate());
    }

    public function testAnotherProductInTheSameRequestFollowsTheStoreSetting(): void
    {
        $this->post = ['product' => ['url_key_create_redirect' => '']];
        $this->idParam = 99;

        self::assertTrue($this->seenDuringGenerate());
    }

    public function testTheChoiceEndsWithTheGeneration(): void
    {
        $this->post = ['product' => ['url_key_create_redirect' => '']];
        $this->seenDuringGenerate();

        self::assertTrue($this->config->isSetFlag(self::PATH, 'store', 1));
    }

    public function testOtherSettingsPassThrough(): void
    {
        $store = $this->createStub(ScopeConfigInterface::class);
        $store->method('getValue')->willReturn('.html');

        self::assertSame('.html', (new UrlKeyRedirectConfig($store))->getValue('catalog/seo/product_url_suffix'));
    }
}
