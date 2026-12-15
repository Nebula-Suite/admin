<?php

declare(strict_types=1);

namespace Nebula\Theme\Test\Unit\Model\Product\SaveGuard;

use Magento\Catalog\Api\Data\ProductLinkExtensionInterface;
use Magento\Catalog\Api\Data\ProductLinkInterface;
use Magento\Catalog\Model\Product;
use Magento\Catalog\Model\ResourceModel\Product as ProductResource;
use Nebula\Theme\Model\Product\SaveGuard\GroupedLinks;
use PHPUnit\Framework\TestCase;

class GroupedLinksTest extends TestCase
{
    use PostBackedRequest;

    public function testAMissingChildListIsFilledFromTheStoredLinks(): void
    {
        $this->guard()->preserve($this->grouped(), $this->request(['links' => ['related' => [['id' => '9']]]]));

        self::assertSame([
            'related' => [['id' => '9']],
            'associated' => [
                ['id' => '33', 'qty' => '2', 'position' => '0'],
                ['id' => '34', 'qty' => '1', 'position' => '1'],
            ],
        ], $this->post['links']);
    }

    public function testAPostedChildListIsTakenAsSentEvenWhenEmpty(): void
    {
        $this->guard()->preserve($this->grouped(), $this->request(['links' => ['associated' => []]]));

        self::assertSame(['associated' => []], $this->post['links']);
    }

    public function testOtherTypesAreLeftAlone(): void
    {
        $this->guard()->preserve($this->grouped('simple'), $this->request([]));

        self::assertArrayNotHasKey('links', $this->post);
    }

    private function guard(): GroupedLinks
    {
        $resource = $this->createStub(ProductResource::class);
        $resource->method('getProductsIdsBySkus')->willReturn(['24-WG085' => 33, '24-WG086' => 34]);

        return new GroupedLinks($resource);
    }

    private function grouped(string $type = 'grouped'): Product
    {
        $product = $this->createStub(Product::class);
        $product->method('getTypeId')->willReturn($type);
        $product->method('getProductLinks')->willReturn([
            $this->link('associated', '24-WG085', 0, 2.0),
            $this->link('related', '24-MB01', 0, null),
            $this->link('associated', '24-WG086', 1, 1.0),
        ]);

        return $product;
    }

    private function link(string $type, string $sku, int $position, ?float $qty): ProductLinkInterface
    {
        $extension = $this->createStub(ProductLinkExtensionWithQty::class);
        $extension->method('getQty')->willReturn($qty);
        $link = $this->createStub(ProductLinkInterface::class);
        $link->method('getLinkType')->willReturn($type);
        $link->method('getLinkedProductSku')->willReturn($sku);
        $link->method('getPosition')->willReturn($position);
        $link->method('getExtensionAttributes')->willReturn($extension);

        return $link;
    }
}

/**
 * Magento generates `getQty()` from the grouped module's extension attributes; a bare checkout's
 * generated interface is empty, so the stub needs the getter declared here.
 */
interface ProductLinkExtensionWithQty extends ProductLinkExtensionInterface
{
    public function getQty();
}
