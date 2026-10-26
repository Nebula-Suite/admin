<?php

declare(strict_types=1);

namespace Nebula\Theme\Model\Product\SaveGuard;

use Magento\Catalog\Api\Data\ProductInterface;
use Magento\Framework\App\Request\Http;
use Nebula\Theme\Model\Product\SourceItemRows;

/**
 * Keeps a product's stock per source when the sources section did not render, on a shop with more than one source.
 *
 * In multi-source mode core's observer treats a missing `sources[assigned_sources]` as "no sources" and deletes
 * every source item for the SKU. Single-source mode reads the stock fields Nebula already posts, so it is left alone.
 *
 * Only for product types that hold stock themselves: MSI copies the request's sources onto every product saved in
 * the request, so a configurable's rows posted here would overwrite each child the editor saves.
 */
class SourceItems implements SectionPreserverInterface
{
    public function __construct(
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
        $sources = (array) ($request->getPost('sources') ?? []);
        if (
            array_key_exists('assigned_sources', $sources)
            || !$this->sourceItemRows->isPerSource((string) $stored->getTypeId())
        ) {
            return;
        }

        $sources['assigned_sources'] = $this->sourceItemRows->forSku((string) $stored->getSku());
        $request->setPostValue('sources', $sources);
    }
}
