<?php

declare(strict_types=1);

namespace Nebula\Theme\Model\DataProvider;

use Magento\Framework\Api\SearchCriteriaBuilder;
use Magento\Framework\Api\SortOrderBuilder;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\InventoryApi\Api\Data\SourceInterface;
use Magento\InventoryApi\Api\Data\StockInterface;
use Magento\InventoryApi\Api\Data\StockSourceLinkInterface;
use Magento\InventoryApi\Api\GetStockSourceLinksInterface;
use Magento\InventoryApi\Api\SourceRepositoryInterface;
use Magento\InventoryApi\Api\StockRepositoryInterface;
use Magento\InventorySalesApi\Api\Data\SalesChannelInterface;
use Magento\InventoryCatalogApi\Api\DefaultStockProviderInterface;
use Magento\InventorySalesApi\Model\GetAssignedSalesChannelsForStockInterface;
use Nebula\Component\Api\V1\DataProviderInterface;

/**
 * Loads one stock into the NebulaForm fields.
 *
 * Three sources, because the stock form saves through three paths and reads
 * back through three too:
 *
 *  - the row itself (`general[name]`), via `StockSaveProcessor`;
 *  - its sales channels (`sales_channels[website][]`), which
 *    `PopulateWithWebsiteSalesChannelsObserver` picks off the request;
 *  - its source links (`sources[assigned_sources][…]`), which
 *    `StockSourceLinkProcessor` replaces wholesale after the save.
 *
 * Field keys stay bare — `name`, not `general[name]` — because the form
 * declares `settings.fieldPrefix: "general"`, which namespaces the submit names
 * only. `website` and `assigned_sources` carry their own `submitName`, since
 * they belong to different POST roots than the record does.
 */
class StockProvider implements DataProviderInterface
{
    public function __construct(
        private readonly StockRepositoryInterface $stockRepository,
        private readonly GetStockSourceLinksInterface $getStockSourceLinks,
        private readonly SourceRepositoryInterface $sourceRepository,
        private readonly GetAssignedSalesChannelsForStockInterface $getAssignedSalesChannels,
        private readonly DefaultStockProviderInterface $defaultStockProvider,
        private readonly SearchCriteriaBuilder $searchCriteriaBuilder,
        private readonly SortOrderBuilder $sortOrderBuilder
    ) {
    }

    /**
     * @param array<string, mixed> $config
     * @param array<string, mixed> $params
     * @return array<string, mixed>
     */
    public function getData(array $config, array $params = []): array
    {
        $stockId = $params['entityId'] ?? null;

        if ($stockId === null || $stockId === '') {
            return [];
        }

        try {
            $stock = $this->stockRepository->get((int) $stockId);
        } catch (NoSuchEntityException) {
            return [];
        }

        // One lookup, two answers: the multiselect wants the website codes, and
        // deletability wants to know whether *any* channel is assigned. Website
        // is the only channel type Open Source ships, so today the two agree —
        // but core's DeleteButton counts every type, and quietly diverging from
        // it the day another type appears is how a guard rots.
        $channels = $this->getAssignedSalesChannels->execute((int) $stockId);
        $websiteCodes = [];
        foreach ($channels as $channel) {
            if ($channel->getType() === SalesChannelInterface::TYPE_WEBSITE) {
                $websiteCodes[] = (string) $channel->getCode();
            }
        }

        return [
            StockInterface::STOCK_ID => $stock->getStockId(),
            StockInterface::NAME => $stock->getName(),
            'website' => $websiteCodes,
            'assigned_sources' => $this->assignedSources((int) $stockId),
            // Engine-reserved: drops the shell's Delete button. The same two
            // rules core's own DeleteButton applies — it returns no button at
            // all for the default stock or for one that still serves a sales
            // channel — and `settings.deleteUrl` alone cannot express either.
            // The repository guards both regardless; this only stops offering a
            // button that was always going to be refused.
            '_can_delete' => (int) $stockId !== $this->defaultStockProvider->getId()
                && count($channels) === 0,
        ];
    }

    /**
     * The stock's source links in priority order, each carrying the source name
     * so the snippet does not have to look it up per row.
     *
     * @return array<int, array{source_code: string, name: string, priority: int}>
     */
    private function assignedSources(int $stockId): array
    {
        $sortOrder = $this->sortOrderBuilder
            ->setField(StockSourceLinkInterface::PRIORITY)
            ->setAscendingDirection()
            ->create();
        $searchCriteria = $this->searchCriteriaBuilder
            ->addFilter(StockSourceLinkInterface::STOCK_ID, $stockId)
            ->addSortOrder($sortOrder)
            ->create();

        $links = $this->getStockSourceLinks->execute($searchCriteria)->getItems();
        if ($links === []) {
            return [];
        }

        $names = [];
        foreach ($this->sourceRepository->getList()->getItems() as $source) {
            $names[(string) $source->getSourceCode()] = (string) $source->getName();
        }

        $assigned = [];
        foreach ($links as $link) {
            $code = (string) $link->getSourceCode();
            $assigned[] = [
                SourceInterface::SOURCE_CODE => $code,
                SourceInterface::NAME => $names[$code] ?? $code,
                StockSourceLinkInterface::PRIORITY => (int) $link->getPriority(),
            ];
        }

        return $assigned;
    }
}
