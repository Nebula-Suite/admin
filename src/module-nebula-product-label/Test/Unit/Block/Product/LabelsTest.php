<?php

declare(strict_types=1);

namespace Nebula\ProductLabel\Test\Unit\Block\Product;

use Magento\Catalog\Model\Product;
use Magento\Framework\DataObject\IdentityInterface;
use Nebula\ProductLabel\Api\V1\Data\LabelInterface;
use Nebula\ProductLabel\Block\Product\Labels;
use Nebula\ProductLabel\Model\Storefront\LabelResolver;
use PHPUnit\Framework\TestCase;

class LabelsTest extends TestCase
{
    /**
     * An automatic label change cleans the plain `cat_p` tag and this one, and the product page
     * carries only `cat_p_<id>`, so the page has to carry this tag itself.
     */
    public function testThePageCarriesTheTagTheLabelCleanerCleans(): void
    {
        $block = (new \ReflectionClass(Labels::class))->newInstanceWithoutConstructor();

        self::assertInstanceOf(IdentityInterface::class, $block);
        self::assertSame([LabelInterface::CACHE_TAG], $block->getIdentities());
    }

    public function testTheGalleryBlockLeavesTheTextPositionsToTheirOwnBlocks(): void
    {
        self::assertSame(['top-start', 'middle-center'], array_keys($this->block(null)->getLabelsByPosition()));
    }

    public function testATextBlockDrawsOnlyItsOwnPosition(): void
    {
        self::assertSame(['near-price'], array_keys($this->block(['near-price'])->getLabelsByPosition()));
    }

    /**
     * @param string[]|null $positions
     * @return Labels
     */
    private function block(?array $positions): Labels
    {
        $product = $this->createStub(Product::class);
        $product->method('getId')->willReturn(7);

        $resolver = $this->createStub(LabelResolver::class);
        $resolver->method('forProducts')->willReturn([7 => array_map(
            static fn (string $position): array => ['position' => $position],
            ['top-start', 'near-name', 'middle-center', 'near-price']
        )]);

        $block = (new \ReflectionClass(Labels::class))->newInstanceWithoutConstructor();
        (new \ReflectionProperty(Labels::class, 'labelResolver'))->setValue($block, $resolver);
        $block->setData('product', $product);
        if ($positions !== null) {
            $block->setData('positions', $positions);
        }

        return $block;
    }
}
