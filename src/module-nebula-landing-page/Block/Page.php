<?php

declare(strict_types=1);

namespace Nebula\LandingPage\Block;

use Magento\Framework\DataObject\IdentityInterface;
use Magento\Framework\View\Element\Template;
use Magento\Framework\View\Element\Template\Context;
use Nebula\LandingPage\Api\V1\Data\LandingPageInterface;
use Nebula\LandingPage\Model\Registry\CurrentPage;

/**
 * The landing page body, and the block that tells the full page cache when to drop it.
 *
 * Identities are deliberately the page tag plus the listed products, and nothing else. A page
 * listing 500 products would emit 500 tags and turn any catalogue import into a store-wide flush,
 * which is why the free module lists SKUs by hand and Pro will have to make a considered call
 * before the rule engine can produce lists of that size.
 */
class Page extends Template implements IdentityInterface
{
    public const CACHE_TAG = LandingPageInterface::CACHE_TAG;

    public function __construct(
        Context $context,
        private readonly CurrentPage $currentPage,
        array $data = []
    ) {
        parent::__construct($context, $data);
    }

    /**
     * @return string[]
     */
    public function getIdentities(): array
    {
        $page = $this->currentPage->get();

        if ($page === null) {
            return [];
        }

        $identities = [self::CACHE_TAG . '_' . (int) $page->getPageId()];

        // Tagged from the stored list, not the rendered one: a listed page that is off or outside
        // this store view is missing from the hub, and saving it has to purge the hub all the same.
        foreach ($page->getHubPageIds() as $childId) {
            $identities[] = self::CACHE_TAG . '_' . $childId;
        }

        // Likewise every hub listing this page, as any of them can become the breadcrumb's parent.
        $viewModel = $this->getData('view_model');
        if ($viewModel instanceof \Nebula\LandingPage\ViewModel\LandingPage) {
            foreach ($viewModel->getListingHubIds() as $hubId) {
                $identities[] = self::CACHE_TAG . '_' . $hubId;
            }
        }

        foreach ($this->getProductIdentities() as $identity) {
            $identities[] = $identity;
        }

        return array_values(array_unique($identities));
    }

    /**
     * @return string[]
     */
    private function getProductIdentities(): array
    {
        $viewModel = $this->getData('view_model');

        if (!$viewModel instanceof \Nebula\LandingPage\ViewModel\LandingPage) {
            return [];
        }

        $identities = [];
        foreach ($viewModel->getProducts() as $product) {
            if ($product instanceof IdentityInterface) {
                foreach ($product->getIdentities() as $identity) {
                    $identities[] = $identity;
                }
            }
        }

        return $identities;
    }
}
