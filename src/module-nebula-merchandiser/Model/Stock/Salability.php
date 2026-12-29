<?php

declare(strict_types=1);

namespace Nebula\Merchandiser\Model\Stock;

use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Framework\Module\Manager;
use Magento\Framework\ObjectManagerInterface;
use Magento\InventorySalesApi\Api\AreProductsSalableInterface;
use Magento\InventorySalesApi\Api\Data\SalesChannelInterface;
use Magento\InventorySalesApi\Api\StockResolverInterface;
use Magento\Store\Model\StoreManagerInterface;

/**
 * Asks Multi Source Inventory whether each card's product can be sold, which the
 * default stock row cannot say for stock held in another source. Without MSI the
 * row read by {@see StockColumns} stands.
 *
 * A store view is answered by its website's stock. All store views is salable
 * when any website's stock can sell it.
 *
 * MSI is resolved on use so that the module still builds with it disabled.
 */
class Salability
{
    public function __construct(
        private readonly Manager $moduleManager,
        private readonly ObjectManagerInterface $objectManager,
        private readonly StoreManagerInterface $storeManager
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
        if ($items === [] || !$this->moduleManager->isEnabled('Magento_InventorySales')) {
            return $items;
        }

        $stockIds = $this->stockIds($storeId);
        if ($stockIds === []) {
            return $items;
        }

        $areSalable = $this->objectManager->get(AreProductsSalableInterface::class);
        $skus = array_column($items, 'sku');
        $salable = [];
        foreach ($stockIds as $stockId) {
            foreach ($areSalable->execute($skus, $stockId) as $result) {
                if ($result->isSalable()) {
                    $salable[$result->getSku()] = true;
                }
            }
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
