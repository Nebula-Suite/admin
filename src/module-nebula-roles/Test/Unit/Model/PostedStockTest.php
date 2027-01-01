<?php

declare(strict_types=1);

namespace Nebula\Roles\Test\Unit\Model;

use Magento\Catalog\Model\Product;
use Magento\CatalogInventory\Api\StockRegistryInterface;
use Magento\CatalogInventory\Model\Stock\Item;
use Magento\Framework\App\Request\Http;
use Nebula\Roles\Model\PostedStock;
use Nebula\Theme\Model\Product\SourceItemRows;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Every shape in which the product form can carry stock, against what is stored.
 */
class PostedStockTest extends TestCase
{
    private const STORED = ['qty' => '5.0000', 'is_in_stock' => '1', 'backorders' => '0', 'use_config_backorders' => '1'];

    private const ROW = [
        'source_code' => 'default',
        'quantity' => '5.0000',
        'status' => '1',
        'source_status' => true,
        'notify_stock_qty' => '1',
        'notify_stock_qty_use_default' => '1',
    ];

    /** @var array<string, mixed> */
    private array $post = [];

    /** @var array<string, mixed> */
    private array $query = [];

    /**
     * @param array<string, mixed> $post
     * @param bool $expected
     * @param bool $perSource
     * @param array<string, mixed> $query
     * @return void
     */
    #[DataProvider('existingProductCases')]
    public function testExistingProduct(array $post, bool $expected, bool $perSource = false, array $query = []): void
    {
        $this->post = $post;
        $this->query = $query;

        self::assertSame($expected, $this->postedStock($perSource)->changesStock($this->request(), $this->product()));
    }

    /**
     * @return array<string, array{0: array<string, mixed>, 1: bool, 2?: bool, 3?: array<string, mixed>}>
     */
    public static function existingProductCases(): array
    {
        $sources = static fn (array ...$rows): array => ['sources' => ['assigned_sources' => $rows]];
        $matrix = static fn (array $row): array => ['configurable-matrix-serialized' => json_encode([$row])];

        return [
            'no stock at all' => [['product' => ['name' => 'x']], false],
            'the stored quantity' => [['product' => ['quantity_and_stock_status' => ['qty' => '5', 'is_in_stock' => '1']]], false],
            'quantity' => [['product' => ['quantity_and_stock_status' => ['qty' => '6']]], true],
            'stock status' => [['product' => ['quantity_and_stock_status' => ['is_in_stock' => '0']]], true],
            'stock data quantity' => [['product' => ['stock_data' => ['qty' => '6']]], true],
            'advanced inventory' => [['product' => ['stock_data' => ['backorders' => '1']]], true],
            'use config flag' => [['product' => ['stock_data' => ['use_config_backorders' => '0']]], true],
            'quantity in the query string' => [
                ['product' => ['name' => 'x']], true, false, ['product' => ['stock_data' => ['qty' => '6']]],
            ],
            'sources with one source' => [$sources(self::ROW), true],
            'the stored sources' => [$sources(self::ROW), false, true],
            'source quantity' => [$sources(['quantity' => '6'] + self::ROW), true, true],
            'source quantity by its other name' => [$sources(['source_code' => 'default', 'qty' => '6']), true, true],
            'source status' => [$sources(['status' => '0'] + self::ROW), true, true],
            'source threshold' => [$sources(['notify_stock_qty' => '9'] + self::ROW), true, true],
            'another source' => [$sources(['source_code' => 'b'] + self::ROW), true, true],
            'an extra source' => [$sources(self::ROW, ['source_code' => 'b'] + self::ROW), true, true],
            'no sources left' => [['sources' => ['assigned_sources' => '']], true, true],
            'variation without stock' => [$matrix(['id' => 7, 'newProduct' => 0, 'name' => 'x']), false],
            'variation quantity' => [$matrix(['id' => 7, 'newProduct' => 0, 'qty' => '6']), true],
            'new variation at zero' => [$matrix(['newProduct' => 1, 'qty' => '0']), false],
            'new variation quantity' => [$matrix(['newProduct' => 1, 'qty' => '6']), true],
            'variation per source' => [$matrix(['id' => 7, 'quantity_per_source' => [['quantity' => 1]]]), true],
        ];
    }

    public function testNewProductMayNotCarryStock(): void
    {
        $this->post = ['product' => ['name' => 'x']];
        self::assertFalse($this->postedStock(false)->changesStock($this->request(), null));

        $this->post = ['product' => ['stock_data' => ['qty' => '1']]];
        self::assertTrue($this->postedStock(false)->changesStock($this->request(), null));
    }

    public function testKeepStoredPutsTheStoredStockInTheRequest(): void
    {
        $this->post = [
            'product' => ['name' => 'x', 'quantity_and_stock_status' => ['qty' => '5']],
            'configurable-matrix-serialized' => json_encode([['id' => 7, 'name' => 'kid', 'quantity_per_source' => []]]),
        ];
        $request = $this->request();

        $this->postedStock(true)->keepStored($request, $this->product());

        self::assertSame(['name' => 'x', 'stock_data' => self::STORED], $request->getPost('product'));
        self::assertSame($request->getPost('product'), $request->getParam('product'));
        self::assertSame(['assigned_sources' => [self::ROW]], $request->getParam('sources'));
        self::assertSame([['id' => 7, 'name' => 'kid']], json_decode($request->getParam('configurable-matrix-serialized'), true));
    }

    /**
     * @param bool $perSource
     * @return PostedStock
     */
    private function postedStock(bool $perSource): PostedStock
    {
        $item = $this->createStub(Item::class);
        $item->method('getData')->willReturnCallback(static fn (string $key) => self::STORED[$key] ?? null);
        $item->method('getQty')->willReturn(5.0);
        $registry = $this->createStub(StockRegistryInterface::class);
        $registry->method('getStockItem')->willReturn($item);
        $rows = $this->createStub(SourceItemRows::class);
        $rows->method('isPerSource')->willReturn($perSource);
        $rows->method('forSku')->willReturn([self::ROW]);

        return new PostedStock($registry, $rows);
    }

    /**
     * @return Product
     */
    private function product(): Product
    {
        $product = $this->createStub(Product::class);
        $product->method('getId')->willReturn(3);
        $product->method('getSku')->willReturn('SKU-1');
        $product->method('getTypeId')->willReturn('simple');

        return $product;
    }

    /**
     * @return Http a request in which, as in core, a query string value wins over the posted one
     */
    private function request(): Http
    {
        $request = $this->createStub(Http::class);
        $request->method('getPost')->willReturnCallback(fn ($key) => $this->post[$key] ?? null);
        $request->method('getParam')->willReturnCallback(fn ($key) => $this->query[$key] ?? $this->post[$key] ?? null);
        $request->method('setPostValue')->willReturnCallback(function ($key, $value) use ($request) {
            $this->post[$key] = $value;
            return $request;
        });
        $request->method('setParam')->willReturnCallback(function ($key, $value) use ($request) {
            $this->query[$key] = $value;
            return $request;
        });

        return $request;
    }
}
