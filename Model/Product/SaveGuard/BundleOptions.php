<?php

declare(strict_types=1);

namespace Nebula\Theme\Model\Product\SaveGuard;

use Magento\Catalog\Api\Data\ProductInterface;
use Magento\Framework\App\Request\Http;
use Magento\Framework\Exception\LocalizedException;

/**
 * Refuses a bundle save whose bundle items section did not load.
 *
 * Core resets every option when `bundle_options` is absent. The section always posts its options when it runs, so
 * absence means the component failed; refusing keeps the options and tells the merchant to reload.
 */
class BundleOptions implements SectionPreserverInterface
{
    /**
     * @param \Magento\Catalog\Api\Data\ProductInterface $stored
     * @param \Magento\Framework\App\Request\Http $request
     * @return void
     * @throws \Magento\Framework\Exception\LocalizedException
     */
    public function preserve(ProductInterface $stored, Http $request): void
    {
        if ($stored->getTypeId() === 'bundle' && $request->getPost('bundle_options') === null) {
            throw new LocalizedException(__(
                'The bundle items did not load, so nothing was saved. Reload the page and try again.'
            ));
        }
    }
}
