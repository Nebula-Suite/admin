<?php

declare(strict_types=1);

namespace Nebula\Theme\Model\DashboardAction;

use Magento\Backend\Model\UrlInterface;
use Magento\Framework\Module\Manager as ModuleManager;
use Magento\Review\Model\Review;
use Magento\Review\Model\ResourceModel\Review\CollectionFactory;
use Nebula\Core\Api\V1\DashboardActionProviderInterface;

/**
 * Dashboard "needs attention" card for reviews awaiting moderation. Surfaces the
 * pending count with a link straight to the pending queue, so the merchant sees
 * it on the dashboard rather than having to hunt through the menu.
 */
class PendingReviewsAction implements DashboardActionProviderInterface
{
    public function __construct(
        private readonly CollectionFactory $collectionFactory,
        private readonly UrlInterface $url,
        private readonly ModuleManager $moduleManager
    ) {
    }

    /**
     * @return array<int, array{label: string, count: int, url: string, description: string}>
     */
    public function getActions(): array
    {
        // Same guard as PendingReviewsBadge: with Magento_Review disabled there is no queue, no
        // route to link to, and nothing to count. Retained reference implementation rather than
        // live defensive code, for the reason recorded at that one (Nebula-Admin#214): the
        // condition cannot be false on an install with an admin, and the pattern is worth keeping
        // where a reader will find it.
        if (!$this->moduleManager->isEnabled('Magento_Review')) {
            return [];
        }

        $count = (int) $this->collectionFactory->create()
            ->addStatusFilter(Review::STATUS_PENDING)
            ->getSize();

        if ($count === 0) {
            return [];
        }

        return [[
            'label' => (string) __('Pending Reviews'),
            'count' => $count,
            'url' => $this->url->getUrl('review/product/pending'),
            'description' => (string) __('Awaiting moderation'),
        ]];
    }
}
