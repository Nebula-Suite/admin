<?php

declare(strict_types=1);

namespace Nebula\Theme\Model\Product\SaveGuard;

use Magento\Catalog\Api\Data\ProductInterface;
use Magento\Framework\App\Request\Http;

/**
 * Puts one section's stored data back into a product save request when the Nebula form did not render that section.
 *
 * Core's save reads an absent type field as "empty" and deletes or converts accordingly, so a section that never
 * reached the page must not be allowed to say "empty". A rendered section posts its marker in `nebula_sections[]`
 * and is trusted as sent, which keeps "the merchant emptied it" meaning empty.
 */
interface SectionPreserverInterface
{
    /**
     * @param \Magento\Catalog\Api\Data\ProductInterface $stored the product as saved, before this request
     * @param \Magento\Framework\App\Request\Http $request the save request, amended in place
     * @return void
     * @throws \Magento\Framework\Exception\LocalizedException when the data cannot be preserved and saving would lose it
     */
    public function preserve(ProductInterface $stored, Http $request): void;
}
