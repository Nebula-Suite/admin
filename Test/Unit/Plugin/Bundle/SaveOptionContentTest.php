<?php

declare(strict_types=1);

namespace Nebula\Theme\Test\Unit\Plugin\Bundle;

use Magento\Bundle\Api\Data\LinkInterfaceFactory;
use Magento\Bundle\Api\Data\OptionInterfaceFactory;
use Magento\Bundle\Controller\Adminhtml\Product\Initialization\Helper\Plugin\Bundle as CoreBundleHelper;
use Magento\Bundle\Model\Option\SaveAction;
use Magento\Catalog\Api\Data\ProductCustomOptionInterfaceFactory;
use Magento\Catalog\Api\Data\ProductInterface;
use Magento\Catalog\Controller\Adminhtml\Product\Initialization\Helper;
use Magento\Catalog\Model\Product;
use Magento\Catalog\Model\ProductRepository;
use Magento\Framework\App\Request\Http;
use Magento\Framework\DataObject;
use Magento\Store\Model\StoreManager;
use Nebula\Theme\Model\Bundle\OptionContent;
use Nebula\Theme\Plugin\Bundle\SaveOptionContent;
use PHPUnit\Framework\TestCase;

/**
 * One builder POST with an edited option, a deleted one and a new one, run through core's own
 * bundle helper: the content has to land on the ids core saved, and never on the deleted option.
 */
class SaveOptionContentTest extends TestCase
{
    private const EXISTING = 11;
    private const DELETED = 12;
    private const NEW = 13;

    /**
     * @param array<string, mixed> $option
     * @return array<string, mixed>
     */
    private function posted(array $option): array
    {
        return $option + [
            'title' => 'Option', 'type' => 'radio', 'required' => '1', 'position' => 1, 'delete' => '',
            'bundle_selections' => [[
                'product_id' => 5, 'selection_qty' => 1, 'selection_price_value' => 0, 'selection_price_type' => 0,
                'is_default' => '1', 'selection_can_change_qty' => '0', 'position' => 1, 'selection_id' => '', 'delete' => '',
            ]],
        ];
    }

    /**
     * Core's helper builds the option objects from the POST; saveBulk then gives the new one an id.
     *
     * @param array<int, array<string, mixed>> $post
     * @param int $storeId
     * @return array{0: Product, 1: DataObject[]}
     */
    private function saveThroughCore(array $post, int $storeId): array
    {
        $request = $this->createStub(Http::class);
        $request->method('getPost')->willReturnMap([
            ['bundle_options', null, ['bundle_options' => $post]],
            ['affect_bundle_product_selections', null, '1'],
        ]);
        $optionFactory = $this->createStub(OptionInterfaceFactory::class);
        $optionFactory->method('create')->willReturnCallback(static fn (array $args) => new DataObject($args['data']));
        $linkFactory = $this->createStub(LinkInterfaceFactory::class);
        $linkFactory->method('create')->willReturnCallback(static fn (array $args) => new DataObject($args['data']));
        $child = $this->createStub(ProductInterface::class);
        $child->method('getSku')->willReturn('child');
        $repository = $this->createStub(ProductRepository::class);
        $repository->method('getById')->willReturn($child);

        $product = $this->getMockBuilder(Product::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['getExtensionAttributes', 'setExtensionAttributes', 'getSku', 'getStoreId'])
            ->getMock();
        // Every method is stubbed, whatever this install's generated interface declares; the two
        // the bundle helper uses keep what it sets.
        $extension = $this->createMock(BundleProductExtension::class);
        $bundleOptions = null;
        $extension->method('setBundleProductOptions')->willReturnCallback(
            static function ($options) use (&$bundleOptions, &$extension) {
                $bundleOptions = $options;
                return $extension;
            }
        );
        $extension->method('getBundleProductOptions')->willReturnCallback(static function () use (&$bundleOptions) {
            return $bundleOptions;
        });
        $product->method('getExtensionAttributes')->willReturn($extension);
        $product->method('getSku')->willReturn('bundle');
        $product->method('getStoreId')->willReturn($storeId);
        $product->setData('price_type', 1);

        (new CoreBundleHelper(
            $request,
            $optionFactory,
            $linkFactory,
            $repository,
            $this->createStub(StoreManager::class),
            $this->createStub(ProductCustomOptionInterfaceFactory::class)
        ))->afterInitialize($this->createStub(Helper::class), $product);

        /** @var DataObject[] $options */
        $options = $extension->getBundleProductOptions();
        foreach ($options as $option) {
            if (!$option->getData('option_id')) {
                $option->setData('option_id', self::NEW);
            }
        }
        return [$product, $options];
    }

    public function testAMixedPostLandsOnTheSavedIdsAndSkipsTheDeletedOption(): void
    {
        [$product, $options] = $this->saveThroughCore([
            $this->posted(['option_id' => (string) self::EXISTING, 'nebula_description' => 'Edited', 'nebula_image' => 'wysiwyg/a.jpg', 'nebula_view' => 'chips']),
            $this->posted(['option_id' => (string) self::DELETED, 'delete' => '1', 'nebula_description' => 'Gone']),
            $this->posted(['option_id' => '', 'nebula_description' => 'Brand new', 'nebula_image' => '']),
        ], 0);

        $written = [];
        $content = $this->createMock(OptionContent::class);
        $content->method('write')->willReturnCallback(
            static function (int $id, int $store, ?string $description, ?string $image, ?string $view = null) use (&$written): void {
                $written[$id] = [$store, $description, $image, $view];
            }
        );

        (new SaveOptionContent($content))->afterSaveBulk($this->createStub(SaveAction::class), null, $product, $options);

        self::assertSame([
            self::EXISTING => [0, 'Edited', 'wysiwyg/a.jpg', 'chips'],
            self::NEW => [0, 'Brand new', '', null],
        ], $written);
    }

    public function testAnOptionThatPostedNoContentKeysKeepsItsStoredContent(): void
    {
        [$product, $options] = $this->saveThroughCore([$this->posted(['option_id' => (string) self::EXISTING])], 2);

        $content = $this->createMock(OptionContent::class);
        $content->expects(self::never())->method('write');

        (new SaveOptionContent($content))->afterSaveBulk($this->createStub(SaveAction::class), null, $product, $options);
    }

    public function testAStoreViewSaveWritesTheDescriptionForThatStore(): void
    {
        [$product, $options] = $this->saveThroughCore([
            $this->posted(['option_id' => (string) self::EXISTING, 'nebula_description' => 'Hallo']),
        ], 2);

        $content = $this->createMock(OptionContent::class);
        $content->expects(self::once())->method('write')->with(self::EXISTING, 2, 'Hallo', null, null);

        (new SaveOptionContent($content))->afterSaveBulk($this->createStub(SaveAction::class), null, $product, $options);
    }
}
