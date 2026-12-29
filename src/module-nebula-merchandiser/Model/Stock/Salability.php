<?php

declare(strict_types=1);

namespace Nebula\Merchandiser\Model\Stock;

use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Framework\Module\Manager;
use Magento\Framework\ObjectManagerInterface;
use Magento\InventoryCatalogApi\Api\DefaultStockProviderInterface;
use Magento\InventorySalesApi\Api\Data\SalesChannelInterface;
use Magento\InventorySalesApi\Api\StockResolverInterface;
use Magento\InventorySalesApi\Model\GetStockItemsDataInterface;
use Magento\Store\Model\StoreManagerInterface;
use Psr\Log\LoggerInterface;

/**
 * Asks Multi Source Inventory whether each card's product can be sold, which the
 * default stock row cannot say for stock held in another source. Without MSI, or
 * when its index cannot be read, the row read by {@see StockColumns} stands.
 *
 * A store view is answered by its website's stock. All store views is salable
 * when any website's stock can sell it.
 *
 * The stock index answers all cards of a page in one read per stock. MSI's own
 * salability service runs its whole condition chain once per product.
 *
 * MSI is resolved on use so that the module still builds with it disabled.
 */
class Salability
{
    public function __construct(
        private readonly Manager $moduleManager,
        private readonly ObjectManagerInterface $objectManager,
        private readonly StoreManagerInterface $storeManager,
        private readonly LoggerInterface $logger
    ) {
    }

    /**
     * @template T of array{sku: string, in_stock: bool}
     * @param list<T> $items
     * @param int $storeId
     * @return list<T>
     */
    public function mark(array $items, int $storeId): array
    {
        if ($items === [] || !$this->moduleManager->isEnabled('Magento_InventoryIndexer')) {
            return $items;
        }

        $stockIds = $this->stockIds($storeId);
        if ($stockIds === []) {
            return $items;
        }

        $stockData = $this->objectManager->get(GetStockItemsDataInterface::class);
        $defaultStockId = (int) $this->objectManager->get(DefaultStockProviderInterface::class)->getId();
        $skus = array_column($items, 'sku');
        $salable = [];
        try {
            foreach ($stockIds as $stockId) {
                $rows = $stockData->execute($skus, $stockId);
                foreach ($items as $item) {
                    $row = $rows[$item['sku']] ?? null;
                    // The default stock has no index row for a disabled product; other stocks
                    // have none for a product they do not hold.
                    $canSell = $row === null
                        ? $stockId === $defaultStockId && $item['in_stock']
                        : !empty($row[GetStockItemsDataInterface::IS_SALABLE]);
                    if ($canSell) {
                        $salable[$item['sku']] = true;
                    }
                }
            }
        } catch (LocalizedException $exception) {
            $this->logger->warning('Merchandiser cards keep the default stock row: ' . $exception->getMessage());

            return $items;
        }

        foreach ($items as &$item) {
            $item['in_stock'] = isset($salable[$item['sku']]);
        }
        unset($item);

        return $items;
    }

    /**
     * @return list<int>
     */
    private function stockIds(int $storeId): array
    {
        $websites = $storeId > 0
            ? [$this->storeManager->getWebsite($this->storeManager->getStore($storeId)->getWebsiteId())]
            : $this->storeManager->getWebsites();
        $resolver = $this->objectManager->get(StockResolverInterface::class);

        $ids = [];
        foreach ($websites as $website) {
            try {
                $stock = $resolver->execute(SalesChannelInterface::TYPE_WEBSITE, (string) $website->getCode());
            } catch (NoSuchEntityException) {
                continue;
            }
            $ids[(int) $stock->getStockId()] = (int) $stock->getStockId();
        }

        return array_values($ids);
    }
}
