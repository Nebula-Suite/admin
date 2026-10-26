<?php

declare(strict_types=1);

namespace Nebula\Theme\ViewModel;

use Magento\Framework\Api\SearchCriteriaBuilder;
use Magento\Framework\Api\SortOrderBuilder;
use Magento\Framework\View\Element\Block\ArgumentInterface;
use Magento\InventoryApi\Api\Data\StockSourceLinkInterface;
use Magento\InventoryApi\Api\GetStockSourceLinksInterface;
use Magento\InventoryApi\Api\SourceRepositoryInterface;

/**
 * The Assigned Sources column on the stocks listing.
 *
 * Built once for the whole page rather than per row. The registry hands every
 * cell the same ViewModel instance, so the two queries behind
 * {@see linksByStock()} run on the first cell and every later one reads the
 * memoised map — which is the difference between two queries and two per row.
 *
 * Sources come back in `priority` order, the order the source selection
 * algorithm walks them in, which is the only order that means anything here.
 */
class StockSources implements ArgumentInterface
{
    /** @var array<int, array<int, string>>|null stock id => list of source names, in priority order. */
    private ?array $byStock = null;

    public function __construct(
        private readonly GetStockSourceLinksInterface $getStockSourceLinks,
        private readonly SourceRepositoryInterface $sourceRepository,
        private readonly SearchCriteriaBuilder $searchCriteriaBuilder,
        private readonly SortOrderBuilder $sortOrderBuilder
    ) {
    }

    /**
     * Source names assigned to a stock, in priority order.
     *
     * @param mixed $stockId
     * @return array<int, string>
     */
    public function getSourceNames(mixed $stockId): array
    {
        if ($stockId === null || $stockId === '') {
            return [];
        }

        return $this->linksByStock()[(int) $stockId] ?? [];
    }

    /**
     * @return array<int, array<int, string>>
     */
    private function linksByStock(): array
    {
        if ($this->byStock !== null) {
            return $this->byStock;
        }

        $namesByCode = [];
        foreach ($this->sourceRepository->getList()->getItems() as $source) {
            $namesByCode[(string) $source->getSourceCode()] = (string) $source->getName();
        }

        $sortOrder = $this->sortOrderBuilder
            ->setField(StockSourceLinkInterface::PRIORITY)
            ->setAscendingDirection()
            ->create();
        $searchCriteria = $this->searchCriteriaBuilder->addSortOrder($sortOrder)->create();

        $map = [];
        foreach ($this->getStockSourceLinks->execute($searchCriteria)->getItems() as $link) {
            $code = (string) $link->getSourceCode();
            // A link can outlive its source only through a direct DB edit, but
            // showing the bare code beats showing a blank chip if it happens.
            $map[(int) $link->getStockId()][] = $namesByCode[$code] ?? $code;
        }

        $this->byStock = $map;

        return $this->byStock;
    }
}
