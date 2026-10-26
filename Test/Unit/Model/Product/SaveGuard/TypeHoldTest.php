<?php

declare(strict_types=1);

namespace Nebula\Theme\Test\Unit\Model\Product\SaveGuard;

use Magento\Catalog\Model\Product;
use Magento\Catalog\Model\Product\TypeTransitionManager;
use Magento\Framework\Exception\LocalizedException;
use Nebula\Theme\Model\Product\SaveGuard\BundleOptions;
use Nebula\Theme\Model\Product\SaveGuard\DownloadableType;
use Nebula\Theme\Model\Product\SaveGuard\HeldTypes;
use Nebula\Theme\Plugin\Catalog\HoldProductTypeOnSave;
use PHPUnit\Framework\TestCase;

/**
 * The downloadable hold and the bundle refusal: the two preservers that stop core instead of refilling the post.
 */
class TypeHoldTest extends TestCase
{
    use PostBackedRequest;

    public function testADownloadableWithoutItsSectionKeepsItsTypeThroughTheTransition(): void
    {
        $held = new HeldTypes();
        (new DownloadableType($held))->preserve($this->product(52, 'downloadable'), $this->request([]));

        $saving = $this->product(52, 'downloadable');
        $saving->expects(self::once())->method('setTypeId')->with('downloadable');
        $proceeded = false;
        (new HoldProductTypeOnSave($held))->aroundProcessProduct(
            $this->createStub(TypeTransitionManager::class),
            function () use (&$proceeded): void {
                $proceeded = true;
            },
            $saving
        );

        self::assertFalse($proceeded, 'core would convert a downloadable with no posted links to virtual');
    }

    public function testADownloadableWhoseSectionPostedIsLeftToCore(): void
    {
        $held = new HeldTypes();
        (new DownloadableType($held))->preserve(
            $this->product(52, 'downloadable'),
            $this->request(['downloadable' => ['link' => []]])
        );

        self::assertNull($held->get(52));
    }

    public function testAnUnheldProductGoesThroughCoresTransition(): void
    {
        $proceeded = false;
        (new HoldProductTypeOnSave(new HeldTypes()))->aroundProcessProduct(
            $this->createStub(TypeTransitionManager::class),
            function () use (&$proceeded): void {
                $proceeded = true;
            },
            $this->product(1, 'simple')
        );

        self::assertTrue($proceeded);
    }

    public function testABundleWhoseItemsDidNotLoadIsRefused(): void
    {
        $this->expectException(LocalizedException::class);

        (new BundleOptions())->preserve($this->product(46, 'bundle'), $this->request([]));
    }

    public function testABundleWithPostedItemsIsAllowed(): void
    {
        (new BundleOptions())->preserve($this->product(46, 'bundle'), $this->request(['bundle_options' => []]));

        $this->addToAssertionCount(1);
    }

    private function product(int $id, string $type): Product
    {
        $product = $this->createMock(Product::class);
        $product->method('getId')->willReturn($id);
        $product->method('getTypeId')->willReturn($type);

        return $product;
    }
}
