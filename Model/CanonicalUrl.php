<?php

declare(strict_types=1);

namespace Nebula\LandingPage\Model;

use Magento\Store\Model\StoreManagerInterface;
use Nebula\LandingPage\Api\V1\Data\LandingPageInterface;

/**
 * The canonical target for a landing page, or null when the merchant asked for no canonical tag.
 *
 * One service rather than logic in both the controller (which emits the link) and the view model
 * (which the templates read), so the two can never disagree about what this page claims to be.
 */
class CanonicalUrl
{
    public function __construct(
        private readonly StoreManagerInterface $storeManager,
        private readonly StoreUrlKey $storeUrlKey
    ) {
    }

    public function for(LandingPageInterface $page): ?string
    {
        return match ($page->getCanonicalMode()) {
            LandingPageInterface::CANONICAL_NONE => null,
            LandingPageInterface::CANONICAL_CUSTOM => $page->getCanonicalUrl() ?: null,
            default => $this->pageUrl($page),
        };
    }

    /**
     * The page's own URL in the current store view, whatever its canonical mode.
     */
    public function pageUrl(LandingPageInterface $page): string
    {
        $store = $this->storeManager->getStore();

        return $store->getBaseUrl() . $this->storeUrlKey->for($page, (int) $store->getId());
    }
}
