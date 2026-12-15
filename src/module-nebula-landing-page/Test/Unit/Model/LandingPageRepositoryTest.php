<?php

declare(strict_types=1);

namespace Nebula\LandingPage\Test\Unit\Model;

use Magento\Framework\Api\SearchCriteria\CollectionProcessorInterface;
use Magento\Framework\Api\SearchCriteria;
use Magento\Framework\Exception\CouldNotSaveException;
use Magento\Framework\Exception\NoSuchEntityException;
use PHPUnit\Framework\TestCase;
use Nebula\LandingPage\Api\V1\Data\LandingPageSearchResultsInterface;
use Nebula\LandingPage\Api\V1\Data\LandingPageSearchResultsInterfaceFactory;
use Nebula\LandingPage\Model\LandingPage;
use Nebula\LandingPage\Model\LandingPageFactory;
use Nebula\LandingPage\Model\LandingPageRepository;
use Nebula\LandingPage\Model\LandingPageSearchResults;
use Nebula\LandingPage\Model\ResourceModel\LandingPage as LandingPageResource;
use Nebula\LandingPage\Model\ResourceModel\LandingPage\Collection;
use Nebula\LandingPage\Model\ResourceModel\LandingPage\CollectionFactory;

class LandingPageRepositoryTest extends TestCase
{
    private LandingPageResource $resource;
    private LandingPageFactory $pageFactory;
    private CollectionFactory $collectionFactory;
    private LandingPageSearchResultsInterfaceFactory $searchResultsFactory;
    private LandingPageRepository $repository;

    protected function setUp(): void
    {
        $this->resource = $this->createMock(LandingPageResource::class);
        $this->pageFactory = $this->createMock(LandingPageFactory::class);
        $this->collectionFactory = $this->createMock(CollectionFactory::class);
        $this->searchResultsFactory = $this->createMock(LandingPageSearchResultsInterfaceFactory::class);

        $this->repository = new LandingPageRepository(
            $this->resource,
            $this->pageFactory,
            $this->collectionFactory,
            $this->searchResultsFactory,
            $this->createMock(CollectionProcessorInterface::class)
        );
    }

    public function testAnUnknownIdIsAnExceptionAndNotAnEmptyModel(): void
    {
        $page = $this->createMock(LandingPage::class);
        $page->method('getId')->willReturn(null);
        $this->pageFactory->method('create')->willReturn($page);

        $this->expectException(NoSuchEntityException::class);
        $this->repository->getById(404);
    }

    public function testAnUnclaimedUrlKeyIsNull(): void
    {
        $this->resource->method('findOtherPageUsingKey')->willReturn(null);
        $this->pageFactory->expects(self::never())->method('create');

        self::assertNull($this->repository->getByUrlKey('black-friday', 1));
    }

    /**
     * The lookup has to go through the resource, which honours store view URL keys, and not
     * filter the default url_key column, which would miss a key set only on the store view.
     */
    public function testAStoreViewUrlKeyReturnsThePage(): void
    {
        $this->resource->expects(self::once())->method('findOtherPageUsingKey')
            ->with('vendredi-noir', 2, 0)
            ->willReturn(12);
        $page = $this->loadedPage(12, [2]);

        self::assertSame($page, $this->repository->getByUrlKey('vendredi-noir', 2));
    }

    public function testAPageAssignedToAllStoreViewsIsFoundInAnyOfThem(): void
    {
        $this->resource->method('findOtherPageUsingKey')->willReturn(12);
        $page = $this->loadedPage(12, [0]);

        self::assertSame($page, $this->repository->getByUrlKey('black-friday', 3));
    }

    public function testAPageNotAssignedToTheStoreViewIsNull(): void
    {
        $this->resource->method('findOtherPageUsingKey')->willReturn(12);
        $this->loadedPage(12, [1]);

        self::assertNull($this->repository->getByUrlKey('vendredi-noir', 2));
    }

    public function testAPageDeletedBetweenLookupAndLoadIsNull(): void
    {
        $this->resource->method('findOtherPageUsingKey')->willReturn(12);
        $this->loadedPage(null, []);

        self::assertNull($this->repository->getByUrlKey('black-friday', 1));
    }

    /**
     * A driver level failure has to surface as the documented exception, not as whatever the
     * adapter threw, or callers cannot catch it.
     */
    public function testASaveFailureBecomesCouldNotSave(): void
    {
        $page = $this->createMock(LandingPage::class);
        $this->resource->method('save')->willThrowException(new \RuntimeException('deadlock'));

        $this->expectException(CouldNotSaveException::class);
        $this->expectExceptionMessageMatches('/deadlock/');
        $this->repository->save($page);
    }

    public function testAListCarriesItsItemsTotalAndCriteria(): void
    {
        $page = $this->createMock(LandingPage::class);
        $collection = $this->createMock(Collection::class);
        $collection->method('getItems')->willReturn([7 => $page]);
        $collection->method('getSize')->willReturn(31);
        $this->collectionFactory->method('create')->willReturn($collection);
        $this->searchResultsFactory->method('create')->willReturn(new LandingPageSearchResults());
        $criteria = new SearchCriteria();

        $results = $this->repository->getList($criteria);

        self::assertSame([7 => $page], $results->getItems());
        self::assertSame(31, $results->getTotalCount());
        self::assertSame($criteria, $results->getSearchCriteria());
    }

    /**
     * A mocked factory cannot see a preference that fails getList()'s typed return, so this reads
     * the real one.
     */
    public function testTheSearchResultsPreferenceImplementsTheInterface(): void
    {
        $di = simplexml_load_file(dirname(__DIR__, 3) . '/etc/di.xml');
        $type = (string) ($di->xpath(
            '//preference[@for="' . LandingPageSearchResultsInterface::class . '"]/@type'
        )[0] ?? '');

        self::assertTrue(is_a($type, LandingPageSearchResultsInterface::class, true), $type);
    }

    /**
     * @param int[] $storeIds
     * @return LandingPage
     */
    private function loadedPage(?int $pageId, array $storeIds): LandingPage
    {
        $page = $this->createMock(LandingPage::class);
        $page->method('getId')->willReturn($pageId);
        $page->method('getStoreIds')->willReturn($storeIds);
        $this->pageFactory->method('create')->willReturn($page);

        return $page;
    }
}
