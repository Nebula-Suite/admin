<?php

declare(strict_types=1);

namespace Nebula\Theme\ViewModel;

use Magento\Framework\View\Element\Block\ArgumentInterface;
use Magento\InventoryApi\Api\SourceRepositoryInterface;
use Magento\InventoryCatalogApi\Api\DefaultSourceProviderInterface;
use Magento\InventoryCatalogApi\Api\DefaultStockProviderInterface;

/**
 * The source picker on the stock form.
 *
 * Deliberately stricter than core's, which offers the whole source listing and
 * lets the save refuse. `AssignToDefaultStockDefaultSourceValidator` rejects
 * *any* link touching the default source or the default stock, except the
 * default/default pair that ships with the install — so on the default stock
 * there is nothing to add, and on every other stock the default source is the
 * one thing that cannot be added. Offering a choice the save will reject is a
 * worse page than not offering it.
 *
 * RUNTIME COUPLING: the MSI modules. Four `magento/module-inventory-*` requires were dropped
 * from this package's manifest on 2026-09-18 as part of the ten (Nebula-Admin#214): they are
 * guaranteed by `magento/inventory-metapackage` under `magento/product-community-edition`, and a
 * require was never what kept them switched on. Single-source merchants routinely disable MSI,
 * which the requires made impossible for anyone installing Nebula, and did not protect against.
 *
 * `SourceRepositoryInterface`, `DefaultSourceProviderInterface` and `DefaultStockProviderInterface`
 * are resolved here and in `StockSources`, `Model\DataProvider\SourceProvider`,
 * `Model\DataProvider\StockProvider` and `Plugin\Inventory\KeepFailedSourceSaveOnEdit`. With MSI
 * off, those screens fatal rather than degrading, which is the defect the requires were standing
 * in for and is still open.
 *
 * The stock's current assignments do not come from here: they arrive as
 * `assigned_sources` in the form's entity data, so the snippet renders from one
 * source of truth and the provider does the link lookup once.
 */
class StockAssignedSources implements ArgumentInterface
{
    public function __construct(
        private readonly SourceRepositoryInterface $sourceRepository,
        private readonly DefaultSourceProviderInterface $defaultSourceProvider,
        private readonly DefaultStockProviderInterface $defaultStockProvider
    ) {
    }

    /**
     * @param mixed $stockId Null or empty on a new stock.
     * @return array<int, array{code: string, name: string}>
     */
    public function getSelectableSources(mixed $stockId): array
    {
        // The default stock's assignment is fixed; nothing may be added to it.
        if ($stockId !== null && $stockId !== '' && (int) $stockId === $this->defaultStockProvider->getId()) {
            return [];
        }

        $defaultCode = (string) $this->defaultSourceProvider->getCode();
        $sources = [];

        foreach ($this->sourceRepository->getList()->getItems() as $source) {
            $code = (string) $source->getSourceCode();
            if ($code === $defaultCode) {
                continue;
            }
            $sources[] = ['code' => $code, 'name' => (string) $source->getName()];
        }

        return $sources;
    }

    /**
     * Whether this stock's source list is fixed (the default stock's is).
     *
     * @param mixed $stockId
     */
    public function isLocked(mixed $stockId): bool
    {
        return $stockId !== null
            && $stockId !== ''
            && (int) $stockId === $this->defaultStockProvider->getId();
    }
}
