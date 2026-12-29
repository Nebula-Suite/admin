<?php

declare(strict_types=1);

namespace Nebula\Theme\Test\Unit\Model\Product;

use Magento\Catalog\Model\Product;
use Magento\Catalog\Model\Product\Option;
use Magento\Catalog\Model\Product\Option\Value;
use Magento\Catalog\Model\Product\Option\ValueFactory;
use Magento\Catalog\Model\Product\OptionFactory;
use Magento\Catalog\Model\ResourceModel\Product\Collection;
use Magento\Catalog\Model\ResourceModel\Product\CollectionFactory;
use Magento\CatalogInventory\Api\Data\StockItemInterface;
use Magento\CatalogInventory\Api\Data\StockItemInterfaceFactory;
use Magento\Framework\App\Request\DataPersistorInterface;
use Nebula\Theme\Model\Product\RefusedNewProduct;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 * What a refused save hands back to the form of a product that does not exist yet.
 */
class RefusedNewProductTest extends TestCase
{
    /** @var array<string, mixed>|null */
    private ?array $stockData = null;

    public function testInputOfTheSameFormComesBack(): void
    {
        $product = $this->product();

        $fields = $this->subject($this->input(['name' => 'Typed', 'website_ids' => ['2']]))->restoreTo($product);

        self::assertSame('Typed', $fields['name']);
        self::assertSame('Typed', $product->getData('name'));
        self::assertSame(['2'], $product->getData('website_ids'));
        self::assertTrue($product->getData(RefusedNewProduct::FLAG));
    }

    /**
     * @param mixed $input
     */
    #[DataProvider('foreignInput')]
    public function testOtherInputIsDroppedAndForgotten(mixed $input): void
    {
        $product = $this->product();

        // The mocked persistor expects one clear() for every case.
        self::assertSame([], $this->subject($input)->restoreTo($product));
        self::assertNull($product->getData('name'));
        self::assertNull($product->getData(RefusedNewProduct::FLAG));
    }

    /**
     * @return array<string, array{mixed}>
     */
    public static function foreignInput(): array
    {
        $fields = ['product' => ['name' => 'Typed']];

        return [
            'nothing parked' => [null],
            'another type' => [[RefusedNewProduct::CONTEXT_FIELD => 'virtual:4'] + $fields],
            'another attribute set' => [[RefusedNewProduct::CONTEXT_FIELD => 'simple:9'] + $fields],
            'an existing product' => [[RefusedNewProduct::CONTEXT_FIELD => ''] + $fields],
            'a form without the marker' => [$fields],
            'no product fields' => [[RefusedNewProduct::CONTEXT_FIELD => 'simple:4']],
        ];
    }

    public function testNothingTickedComesBackAsNothingTicked(): void
    {
        $product = $this->product();

        $this->subject($this->input(['name' => 'Typed']))->restoreTo($product);

        self::assertSame([], $product->getData('website_ids'));
        self::assertSame([], $product->getData('category_ids'));
    }

    public function testInputCannotTurnTheFormIntoAnotherProduct(): void
    {
        $product = $this->product();

        $fields = $this->subject($this->input([
            'entity_id' => '12',
            'type_id' => 'bundle',
            'attribute_set_id' => '9',
            'store_id' => '3',
        ]))->restoreTo($product);

        self::assertSame(['website_ids', 'category_ids', 'media_gallery'], array_slice(array_keys($fields), 0, 3));
        self::assertNull($product->getData('entity_id'));
        self::assertSame('simple', $product->getTypeId());
        self::assertSame(4, $product->getAttributeSetId());
    }

    public function testPicturesCoreAlreadyMovedComeBack(): void
    {
        $fields = $this->subject($this->input([
            'image' => '/a/l/alpha_1.jpg',
            'small_image' => '/r/e/removed.jpg',
            'thumbnail' => 'no_selection',
            'media_gallery' => ['images' => [
                'n0' => ['value_id' => '7', 'file' => '/a/l/alpha_1.jpg', 'new_file' => '/a/l/alpha_1.jpg', 'label' => 'A'],
                'n1' => ['value_id' => '8', 'file' => '/r/e/removed.jpg', 'new_file' => '/r/e/removed.jpg', 'removed' => '1'],
                'n2' => ['file' => '/n/o/not-processed.jpg.tmp'],
            ]],
        ]))->restoreTo($this->product());

        self::assertSame(
            [['file' => '/a/l/alpha_1.jpg', 'value_id' => '7', 'new_file' => '/a/l/alpha_1.jpg', 'label' => 'A']],
            $fields['media_gallery']['images']
        );
        self::assertSame('/a/l/alpha_1.jpg', $fields['image']);
        self::assertNull($fields['small_image'], 'a role on a picture that is gone');
        self::assertNull($fields['thumbnail']);
    }

    /**
     * The class has no file access at all, so a refused path is one the form does not hand on either.
     *
     * @param mixed $path
     */
    #[DataProvider('foreignPaths')]
    public function testAPostedPathOutsideTheProductPicturesIsDropped(mixed $path): void
    {
        $fields = $this->subject($this->input([
            'image' => $path,
            'media_gallery' => ['images' => [['value_id' => '7', 'file' => '/a/l/alpha.jpg', 'new_file' => $path]]],
        ]))->restoreTo($this->product());

        self::assertSame([], $fields['media_gallery']['images']);
        self::assertNull($fields['image']);
    }

    /**
     * @return array<string, array{mixed}>
     */
    public static function foreignPaths(): array
    {
        return [
            'downloadable' => ['../../downloadable/files/links/b/o/book.jpg'],
            'customer' => ['/../../customer/a/b/photo.jpg'],
            'import' => ['/a/l/../../../../import/prices.csv'],
            'absolute' => ['/etc/passwd'],
            'absolute with short folders' => ['/a/b/c/passwd'],
            'encoded dots' => ['/a/l/%2e%2e/%2e%2e/customer/photo.jpg'],
            'encoded slashes' => ['/a/l/..%2f..%2fcustomer%2fphoto.jpg'],
            'dot folders' => ['/./../photo.jpg'],
            'dot name' => ['/a/l/..'],
            'backslash' => ['/a/l/..\\..\\customer\\photo.jpg'],
            'stream wrapper' => ['phar://a/l/photo.jpg'],
            'null byte' => ["/a/l/photo.jpg\0.png"],
            'trailing newline' => ["/a/l/photo.jpg\n"],
            'array' => [['/a/l/alpha.jpg']],
        ];
    }

    public function testOptionsStockSourcesAndLinksComeBack(): void
    {
        $product = $this->product();
        $input = $this->input([
            'quantity_and_stock_status' => ['qty' => '42', 'is_in_stock' => '0'],
            'stock_data' => ['min_qty' => '3'],
            'options' => [
                ['title' => 'Colour', 'values' => [['title' => 'Red'], ['title' => 'Gone', 'is_delete' => '1']]],
                ['title' => 'Dropped', 'is_delete' => '1'],
            ],
        ]);
        $input['nebula_sections'] = ['sources'];
        $input['sources']['assigned_sources'] = [3 => ['source_code' => 's2', 'quantity' => '17']];
        $input['links'] = [
            'related' => [['id' => '5', 'position' => '2'], ['id' => '6', 'position' => '1'], ['id' => '99', 'position' => '3']],
        ];

        $this->subject($input)->restoreTo($product);

        $options = $product->getData('options');
        self::assertCount(1, $options);
        self::assertSame('Colour', $options[0]->getData('title'));
        self::assertSame(['Red'], array_map(static fn (Value $v): string => $v->getData('title'), $options[0]->getValues()));
        self::assertSame(['qty' => '42', 'is_in_stock' => '0', 'min_qty' => '3'], $this->stockData);
        self::assertSame(
            [['source_code' => 's2', 'quantity' => '17']],
            $product->getData(RefusedNewProduct::SOURCE_ROWS)
        );
        $related = $product->getData(RefusedNewProduct::LINKS)['related'];
        self::assertSame([6, 5], array_map(static fn (Product $p): int => (int) $p->getData('entity_id'), $related));
    }

    public function testUnassigningEverySourceDiffersFromAFormWithoutSources(): void
    {
        $without = $this->product();
        $this->subject($this->input([]))->restoreTo($without);
        self::assertNull($without->getData(RefusedNewProduct::SOURCE_ROWS));

        $none = $this->product();
        $this->subject($this->input([]) + ['nebula_sections' => ['sources']])->restoreTo($none);
        self::assertSame([], $none->getData(RefusedNewProduct::SOURCE_ROWS));
    }

    /**
     * @param array<string, mixed> $fields
     * @return array<string, mixed>
     */
    private function input(array $fields): array
    {
        return [RefusedNewProduct::CONTEXT_FIELD => 'simple:4', 'product' => $fields];
    }

    private function product(): Product
    {
        return $this->bare(Product::class)->setData(['type_id' => 'simple', 'attribute_set_id' => 4]);
    }

    /**
     * A real model without its constructor, for its data methods.
     *
     * @template T of object
     * @param class-string<T> $class
     * @return T
     */
    private function bare(string $class): object
    {
        return (new ReflectionClass($class))->newInstanceWithoutConstructor();
    }

    private function subject(mixed $parked): RefusedNewProduct
    {
        $persistor = $this->createMock(DataPersistorInterface::class);
        $persistor->method('get')->with('catalog_product')->willReturn($parked);
        $persistor->expects(self::once())->method('clear')->with('catalog_product');

        $optionFactory = $this->createStub(OptionFactory::class);
        $optionFactory->method('create')->willReturnCallback(fn (): Option => $this->bare(Option::class));
        $valueFactory = $this->createStub(ValueFactory::class);
        $valueFactory->method('create')->willReturnCallback(fn (): Value => $this->bare(Value::class));

        $stockFactory = $this->createStub(StockItemInterfaceFactory::class);
        $stockFactory->method('create')->willReturnCallback(function (array $arguments): StockItemInterface {
            $this->stockData = $arguments['data'];

            return $this->createStub(StockItemInterface::class);
        });

        $collection = $this->createStub(Collection::class);
        $collection->method('getItemById')->willReturnCallback(
            fn (int $id): ?Product => $id === 99 ? null : $this->bare(Product::class)->setData(['entity_id' => $id])
        );
        $collectionFactory = $this->createStub(CollectionFactory::class);
        $collectionFactory->method('create')->willReturn($collection);

        return new RefusedNewProduct(
            $persistor,
            $optionFactory,
            $valueFactory,
            $stockFactory,
            $collectionFactory
        );
    }
}
