<?php

declare(strict_types=1);

namespace Nebula\Theme\Test\Unit\Model\DataProvider;

use Magento\Framework\App\RequestInterface;
use Magento\Framework\ObjectManagerInterface;
use Magento\Framework\Stdlib\DateTime\TimezoneInterface;
use Magento\Review\Model\Review;
use Magento\Review\Model\ResourceModel\Review\Product\Collection as ReviewCollection;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Nebula\Grid\Api\V1\CollectionRegistryInterface;
use Nebula\Theme\Model\DataProvider\PendingReviewCollectionProvider;
use Nebula\Theme\Model\DataProvider\ReviewCollectionProvider;

/**
 * Pins the Reviews custom providers (F4 seam usage):
 *   - the All provider calls addStoreData(), the join the vendor grid does in
 *     `_prepareCollection()` and the generic provider cannot express;
 *   - the Pending provider additionally constrains to pending via
 *     addStatusFilter(STATUS_PENDING).
 *
 * This test had not run since `CollectionProvider` grew its fourth and fifth
 * constructor arguments: it built the providers with three, so every case died
 * on an ArgumentCountError inside a suite that was reporting 99 of them. What
 * it stopped guarding is above; what it never guarded is the interesting part.
 * The provider also carried a `store_id` filter branch that no definition could
 * reach — both review grids call the column `visible_in` and neither declares
 * `store_id` — so a test asserting `addStoreFilter` was asserting a path the
 * application had no way to take. Store filtering now lives in the definition
 * (`filter_index: "stores"`), which is reachable, so there is nothing left here
 * to assert about it.
 */
class ReviewCollectionProviderTest extends TestCase
{
    /**
     * @return array{0: ReviewCollection&\PHPUnit\Framework\MockObject\MockObject, 1: ObjectManagerInterface, 2: CollectionRegistryInterface, 3: LoggerInterface, 4: RequestInterface, 5: TimezoneInterface}
     */
    private function collaborators(): array
    {
        $collection = $this->createMock(ReviewCollection::class);
        $collection->method('getItems')->willReturn([]);
        $collection->method('getSize')->willReturn(0);

        $registry = $this->createMock(CollectionRegistryInterface::class);
        $registry->method('resolve')->willReturn(ReviewCollection::class);

        $objectManager = $this->createMock(ObjectManagerInterface::class);
        $objectManager->method('create')->willReturn($collection);

        // The request is only read by `applyScope()` and the timezone only by
        // date-range filters, neither of which these definitions use — so both
        // are inert here, and a strict mock proves it rather than assuming it.
        $request = $this->createMock(RequestInterface::class);
        $request->expects($this->never())->method('getParam');

        return [
            $collection,
            $objectManager,
            $registry,
            $this->createStub(LoggerInterface::class),
            $request,
            $this->createStub(TimezoneInterface::class),
        ];
    }

    public function testAllProviderAddsStoreData(): void
    {
        [$collection, $om, $registry, $logger, $request, $timezone] = $this->collaborators();

        $collection->expects($this->once())->method('addStoreData');

        $provider = new ReviewCollectionProvider($om, $logger, $registry, $request, $timezone);
        $provider->getData(['collection' => 'review_product.collection', 'columns' => []], ['filters' => []]);
    }

    /**
     * The store filter the provider used to own, taken through the path a
     * request actually travels: a declared column with `filter_index: stores`,
     * which is how both review definitions now express it. The collection's own
     * `addAttributeToFilter('stores')` turns that into `setStoreFilter()`.
     */
    public function testADeclaredStoreFilterReachesTheCollectionUnderItsJoinName(): void
    {
        [$collection, $om, $registry, $logger, $request, $timezone] = $this->collaborators();

        $collection->expects($this->once())
            ->method('addFieldToFilter')
            ->with('stores', ['eq' => '5']);

        $provider = new ReviewCollectionProvider($om, $logger, $registry, $request, $timezone);
        $provider->getData(
            [
                'collection' => 'review_product.collection',
                'columns' => [
                    'visible_in' => ['filter' => 'select', 'filter_index' => 'stores'],
                ],
            ],
            ['filters' => ['visible_in' => '5']]
        );
    }

    /**
     * An undeclared filter key must not reach the collection at all — the guard
     * that stops a query string filtering on an arbitrary column. `store_id` is
     * the specific key the provider used to answer, so it is the right probe.
     */
    public function testAnUndeclaredStoreIdFilterIsIgnored(): void
    {
        [$collection, $om, $registry, $logger, $request, $timezone] = $this->collaborators();

        $collection->expects($this->never())->method('addFieldToFilter');
        $collection->expects($this->never())->method('addStoreFilter');

        $provider = new ReviewCollectionProvider($om, $logger, $registry, $request, $timezone);
        $provider->getData(
            ['collection' => 'review_product.collection', 'columns' => []],
            ['filters' => ['store_id' => '5']]
        );
    }

    public function testPendingProviderAddsStatusFilterAndStoreData(): void
    {
        [$collection, $om, $registry, $logger, $request, $timezone] = $this->collaborators();

        $collection->expects($this->once())
            ->method('addStatusFilter')
            ->with(Review::STATUS_PENDING);
        $collection->expects($this->once())->method('addStoreData');

        $provider = new PendingReviewCollectionProvider($om, $logger, $registry, $request, $timezone);
        $provider->getData(['collection' => 'review_product.collection', 'columns' => []], ['filters' => []]);
    }
}
