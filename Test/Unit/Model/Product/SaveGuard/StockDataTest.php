<?php

declare(strict_types=1);

namespace Nebula\Theme\Test\Unit\Model\Product\SaveGuard;

use Magento\Catalog\Model\Product;
use Magento\CatalogInventory\Api\StockRegistryInterface;
use Magento\CatalogInventory\Model\Stock\Item;
use Nebula\Form\Model\Field\EavFieldResolver;
use Nebula\Theme\Model\Product\SaveGuard\StockData;
use Nebula\Theme\Model\Product\SourceItemRows;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * The server-side half of Siteation/Nebula-Admin#390 case 1.
 *
 * Core reads an unchanged quantity from `stock_data`, which the stock section's script posts. When that script
 * does not run, an unchanged save stored qty 0, out of stock. The preserver fills the stored values in, never
 * over a posted one, and logs that it did so: the log line is how anyone learns the script failed.
 */
class StockDataTest extends TestCase
{
    use PostBackedRequest;

    /** @var list<string> */
    private array $warnings = [];

    public function testAnUnchangedSaveWithoutTheScriptKeepsTheStoredStock(): void
    {
        $this->preserver()->preserve($this->product('simple'), $this->request([
            'product' => ['quantity_and_stock_status' => ['qty' => '64', 'is_in_stock' => '1'], 'stock_data' => ['use_config_manage_stock' => '1']],
        ]));

        self::assertSame(64.0, $this->post['product']['stock_data']['qty']);
        self::assertSame(1, $this->post['product']['stock_data']['is_in_stock']);
        self::assertSame('1', $this->post['product']['stock_data']['use_config_manage_stock']);
        self::assertCount(1, $this->warnings);
        self::assertStringContainsString('42', $this->warnings[0]);
    }

    public function testAPostedValueIsNeverReplaced(): void
    {
        $this->preserver()->preserve($this->product('simple'), $this->request([
            'product' => ['stock_data' => ['qty' => '12', 'is_in_stock' => '0']],
        ]));

        self::assertSame('12', $this->post['product']['stock_data']['qty']);
        self::assertSame('0', $this->post['product']['stock_data']['is_in_stock']);
        self::assertSame([], $this->warnings);
    }

    public function testATypeWithoutQuantityGetsOnlyItsStatus(): void
    {
        $this->preserver()->preserve($this->product('configurable'), $this->request(['product' => []]));

        self::assertArrayNotHasKey('qty', $this->post['product']['stock_data']);
        self::assertSame(1, $this->post['product']['stock_data']['is_in_stock']);
    }

    public function testStockPerSourceHasNothingToFillAndNoWarning(): void
    {
        $this->preserver(true)->preserve($this->product('simple'), $this->request(['product' => []]));

        self::assertArrayNotHasKey('stock_data', $this->post['product']);
        self::assertSame([], $this->warnings);
    }

    private function preserver(bool $perSource = false): StockData
    {
        $item = $this->createStub(Item::class);
        $item->method('getItemId')->willReturn(9);
        $item->method('getQty')->willReturn(64.0);
        $item->method('getIsInStock')->willReturn(true);
        $registry = $this->createStub(StockRegistryInterface::class);
        $registry->method('getStockItem')->willReturn($item);
        $config = $this->createStub(EavFieldResolver::class);
        $config->method('tracksQty')->willReturnCallback(static fn (string $type) => $type === 'simple');
        $logger = $this->createStub(LoggerInterface::class);
        $logger->method('warning')->willReturnCallback(function (string|\Stringable $message): void {
            $this->warnings[] = (string) $message;
        });

        $sources = $this->createStub(SourceItemRows::class);
        $sources->method('isPerSource')->willReturn($perSource);

        return new StockData($registry, $config, $logger, $sources);
    }

    private function product(string $type): Product
    {
        $product = $this->createStub(Product::class);
        $product->method('getId')->willReturn(42);
        $product->method('getTypeId')->willReturn($type);

        return $product;
    }
}
