<?php

declare(strict_types=1);

namespace Nebula\Theme\Plugin\Downloadable;

use Magento\Catalog\Api\Data\ProductInterface;
use Magento\Downloadable\Api\LinkRepositoryInterface;
use Magento\Downloadable\Api\SampleRepositoryInterface;
use Magento\Downloadable\Model\Link\UpdateHandler as LinkUpdateHandler;
use Magento\Framework\App\RequestInterface;

/**
 * Deletes every stored link (or sample) when the Downloadable Information section posted an
 * empty list for it.
 *
 * Core's `Link\UpdateHandler` and `Sample\UpdateHandler` open with `if ($links && ...)`, so an
 * empty list skips the pass that deletes old rows and removing the last link saves as a no-op.
 * The section always posts `nebula_sections[]=downloadable`; with that marker present an empty
 * list is what the merchant asked for. Without it nothing here runs, because an absent section
 * is the save guard's case, not an instruction. Nor when the section's downloadable switch is
 * off: that posts no rows either, and means "stop being downloadable", not "delete the links".
 */
class DeleteEmptiedDownloadableRows
{
    private const SECTION_MARKER = 'downloadable';

    public function __construct(
        private readonly RequestInterface $request,
        private readonly LinkRepositoryInterface $linkRepository,
        private readonly SampleRepositoryInterface $sampleRepository
    ) {
    }

    /**
     * Run after core's link or sample update handler has saved what was posted.
     *
     * @param object $subject Core's link or sample update handler.
     * @param ProductInterface $result The product it saved.
     * @return ProductInterface
     */
    public function afterExecute(object $subject, ProductInterface $result): ProductInterface
    {
        $kind = $subject instanceof LinkUpdateHandler ? 'link' : 'sample';

        if (!$this->sectionPostedEmpty($kind) || !$this->isTheEditedProduct($result)) {
            return $result;
        }

        $sku = (string) $result->getSku();
        if ($kind === 'link') {
            foreach ($this->linkRepository->getList($sku) as $link) {
                $this->linkRepository->delete((int) $link->getId());
            }
        } else {
            foreach ($this->sampleRepository->getList($sku) as $sample) {
                $this->sampleRepository->delete((int) $sample->getId());
            }
        }

        return $result;
    }

    /**
     * True when the section was on the page and posted no live row of this kind.
     *
     * @param string $kind 'link' or 'sample'.
     * @return bool
     */
    private function sectionPostedEmpty(string $kind): bool
    {
        $sections = $this->request->getParam('nebula_sections');
        if (!is_array($sections) || !in_array(self::SECTION_MARKER, $sections, true)) {
            return false;
        }

        // Switched off, the section posts no rows but the product keeps them, as it does in core.
        $product = $this->request->getParam('product');
        if (is_array($product) && ($product['is_downloadable'] ?? null) === '0') {
            return false;
        }

        $posted = $this->request->getParam('downloadable');
        $rows = is_array($posted) && is_array($posted[$kind] ?? null) ? $posted[$kind] : [];
        foreach ($rows as $row) {
            if (is_array($row) && empty($row['is_delete'])) {
                return false;
            }
        }

        return true;
    }

    /**
     * Save & Duplicate saves a copy in the same request; only the product being edited counts.
     *
     * @param ProductInterface $product
     * @return bool
     */
    private function isTheEditedProduct(ProductInterface $product): bool
    {
        $requestId = (int) $this->request->getParam('id');

        return $requestId > 0 && $requestId === (int) $product->getId();
    }
}
