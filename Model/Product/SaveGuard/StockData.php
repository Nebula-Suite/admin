<?php

declare(strict_types=1);

namespace Nebula\Theme\Model\Product\SaveGuard;

use Magento\Catalog\Api\Data\ProductInterface;
use Magento\CatalogInventory\Api\StockRegistryInterface;
use Magento\Framework\App\Request\Http;
use Nebula\Form\Model\Field\EavFieldResolver;
use Nebula\Theme\Model\Product\SourceItemRows;
use Psr\Log\LoggerInterface;

/**
 * Keeps a product's stored quantity and stock status when the stock section's script did not post them.
 *
 * Core's ProcessInventoryDataObserver drops a `quantity_and_stock_status` value equal to the stored one and reads
 * `stock_data` instead, so an unchanged save that sends no `stock_data[qty]` stores qty 0, out of stock
 * (Siteation/Nebula-Admin#390). The stock section's script posts both; this fills in whichever is absent from
 * the stored stock item. It never replaces a posted value, and an edit still wins because core replaces
 * `stock_data` with the changed `quantity_and_stock_status` values.
 *
 * Filling is logged as a warning: a working form never needs it, so the log line reports a script that failed.
 * With more than one source the section shows stock per source and no single quantity at all, so there is
 * nothing to fill and a warning there would be false.
 */
class StockData implements SectionPreserverInterface
{
    public function __construct(
        private readonly StockRegistryInterface $stockRegistry,
        private readonly EavFieldResolver $fieldResolver,
        private readonly LoggerInterface $logger,
        private readonly SourceItemRows $sourceItemRows
    ) {
    }

    /**
     * @param \Magento\Catalog\Api\Data\ProductInterface $stored
     * @param \Magento\Framework\App\Request\Http $request
     * @return void
     */
    public function preserve(ProductInterface $stored, Http $request): void
    {
        if ($this->sourceItemRows->isPerSource((string) $stored->getTypeId())) {
            return;
        }

        $item = $this->stockRegistry->getStockItem((int) $stored->getId());
        if (!$item->getItemId()) {
            return;
        }

        $product = (array) ($request->getPost('product') ?? []);
        $stockData = (array) ($product['stock_data'] ?? []);
        $filled = [];

        if ($this->fieldResolver->tracksQty((string) $stored->getTypeId()) && !array_key_exists('qty', $stockData)) {
            $stockData['qty'] = (float) $item->getQty();
            $filled[] = 'qty';
        }
        if (!array_key_exists('is_in_stock', $stockData)) {
            $stockData['is_in_stock'] = (int) $item->getIsInStock();
            $filled[] = 'is_in_stock';
        }
        if ($filled === []) {
            return;
        }

        $product['stock_data'] = $stockData;
        $request->setPostValue('product', $product);
        $this->logger->warning(sprintf(
            'Nebula product save: product %d posted no stock_data[%s]; kept the stored value. '
            . 'The stock section\'s script did not run on the edit page.',
            (int) $stored->getId(),
            implode('], stock_data[', $filled)
        ));
    }
}
