<?php

declare(strict_types=1);

namespace Nebula\Theme\Test\Unit\Model\Customer;

use Magento\Catalog\Model\Product;
use Magento\Framework\Pricing\PriceCurrencyInterface;
use Magento\Quote\Api\CartRepositoryInterface;
use Magento\Quote\Model\Quote;
use Magento\Quote\Model\Quote\Item;
use Magento\Quote\Model\ResourceModel\Quote\Collection;
use Magento\Quote\Model\ResourceModel\Quote\CollectionFactory;
use Nebula\Theme\Model\Customer\CartSummary;
use Nebula\Theme\Model\Quote\ItemOptions;
use PHPUnit\Framework\TestCase;

/**
 * The customer's Shopping Cart tab offers Configure where core's does: on a line whose product has something to
 * choose. A grouped child or a plain simple has nothing, and a line whose product is gone has nothing either.
 */
class CartSummaryTest extends TestCase
{
    public function testConfigureIsOfferedOnlyWhereTheProductHasSomethingToChoose(): void
    {
        $quote = $this->createStub(Quote::class);
        $quote->method('getAllVisibleItems')->willReturn([
            $this->item(33, $this->product(true)),
            $this->item(43, $this->product(false)),
            $this->item(50, null),
        ]);

        $summary = new CartSummary(
            $this->createStub(CollectionFactory::class),
            $this->createStub(CartRepositoryInterface::class),
            $this->createStub(ItemOptions::class),
            $this->createStub(PriceCurrencyInterface::class)
        );

        $flags = array_column($summary->forQuote($quote)['items'], 'configurable', 'id');

        self::assertSame([33 => true, 43 => false, 50 => false], $flags);
    }

    /**
     * The admin runs at store 0, and the repository only loads a quote whose store is among the ids it is given;
     * the customer's cart is loaded in the store it lives in, through the interface rather than the model.
     */
    public function testTheActiveCartIsLoadedInTheStoreItLivesIn(): void
    {
        $row = $this->createStub(Quote::class);
        $row->method('getId')->willReturn(9);
        $row->method('getStoreId')->willReturn(2);
        $collection = $this->createStub(Collection::class);
        $collection->method('getFirstItem')->willReturn($row);
        $collectionFactory = $this->createStub(CollectionFactory::class);
        $collectionFactory->method('create')->willReturn($collection);

        $quote = $this->createStub(Quote::class);
        $repository = $this->createMock(CartRepositoryInterface::class);
        $repository->expects($this->once())->method('getActive')->with(9, [2])->willReturn($quote);

        $summary = new CartSummary(
            $collectionFactory,
            $repository,
            $this->createStub(ItemOptions::class),
            $this->createStub(PriceCurrencyInterface::class)
        );

        self::assertSame($quote, $summary->activeQuote(3));
    }

    private function product(bool $canConfigure): Product
    {
        $product = $this->createStub(Product::class);
        $product->method('canConfigure')->willReturn($canConfigure);

        return $product;
    }

    private function item(int $id, ?Product $product): Item
    {
        $item = $this->createStub(Item::class);
        $item->method('getId')->willReturn($id);
        $item->method('getProduct')->willReturn($product);

        return $item;
    }
}
