<?php

declare(strict_types=1);

namespace Nebula\Theme\Plugin\Catalog;

use Magento\Catalog\Model\ResourceModel\Product\MediaGalleryValue;
use Magento\Framework\App\RequestInterface;
use Magento\Store\Model\Store;

/**
 * An untouched image at a store view gets no store gallery row from the Nebula form.
 *
 * Core's gallery handler saves a store row for every image on every store view save. With label, position and
 * visibility all on "Use Default Value" that row is all NULL, which reads exactly like no row (the gallery select
 * falls back per column with IFNULL), so the insert is skipped. An existing row is still updated, and a new
 * image still gets its default scope row. Only Nebula's form is touched (it posts `nebula_form_id`).
 */
class SkipInheritedGalleryStoreValues
{
    /**
     * @param \Magento\Framework\App\RequestInterface $request
     */
    public function __construct(private readonly RequestInterface $request)
    {
    }

    /**
     * @param \Magento\Catalog\Model\ResourceModel\Product\MediaGalleryValue $subject
     * @param callable $proceed
     * @param array<string, mixed> $data
     * @return void
     */
    public function aroundSaveGalleryStoreValue(MediaGalleryValue $subject, callable $proceed, array $data): void
    {
        if (
            $this->request->getParam('nebula_form_id') !== null
            && !isset($data['record_id'])
            && (int) ($data['store_id'] ?? Store::DEFAULT_STORE_ID) !== Store::DEFAULT_STORE_ID
            && ($data['label'] ?? null) === null
            && ($data['position'] ?? null) === null
            && ($data['disabled'] ?? null) === null
        ) {
            return;
        }

        $proceed($data);
    }
}
