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

        // A hub is stale the moment one of the pages it lists is renamed, disabled or deleted, so
        // it carries their tags too. Saving a listed page then purges the hub as well as itself.
        foreach ($this->getHubIdentities() as $identity) {
            $identities[] = $identity;
        }

        // The breadcrumb names the hub the page sits under, so renaming that hub purges it as well.
        $viewModel = $this->getData('view_model');
        if ($viewModel instanceof \Nebula\LandingPage\ViewModel\LandingPage) {
            $parent = $viewModel->getParentHub();
            if ($parent !== null) {
                $identities[] = self::CACHE_TAG . '_' . $parent['page_id'];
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
    private function getHubIdentities(): array
    {
        $viewModel = $this->getData('view_model');

        if (!$viewModel instanceof \Nebula\LandingPage\ViewModel\LandingPage) {
            return [];
        }

        $identities = [];
        foreach ($viewModel->getHubPages() as $child) {
            $identities[] = self::CACHE_TAG . '_' . (int) $child['page_id'];
        }

        return $identities;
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
