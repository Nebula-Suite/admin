<?php

declare(strict_types=1);

namespace Nebula\LandingPage\Model\UrlRewrite;

use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Framework\Phrase;
use Magento\Store\Api\StoreRepositoryInterface;
use Magento\UrlRewrite\Service\V1\Data\UrlRewrite;
use Magento\UrlRewrite\Model\UrlFinderInterface;
use Nebula\LandingPage\Model\ResourceModel\LandingPage as LandingPageResource;

/**
 * Refuses a URL key that another entity already routes in the same store view.
 *
 * Landing page slugs share one namespace with categories, products and CMS pages, and no schema
 * constraint can see that. Without this check the save appears to succeed and the rewrite is
 * silently lost or overwritten, which is the worst of both outcomes. Bulk generation in Pro will
 * hit this routinely, so the message names the entity in the way.
 */
class RewriteCollisionCheck
{
    public function __construct(
        private readonly UrlFinderInterface $urlFinder,
        private readonly StoreRepositoryInterface $storeRepository,
        private readonly LandingPageResource $pages
    ) {
    }

    /**
     * @throws LocalizedException when the path belongs to a different entity
     */
    public function assertFree(string $urlKey, int $storeId, int $pageId): void
    {
        $existing = $this->urlFinder->findOneByData([
            UrlRewrite::REQUEST_PATH => $urlKey,
            UrlRewrite::STORE_ID => $storeId,
        ]);

        if ($existing === null) {
            $this->assertNoOtherPageHoldsIt($urlKey, $storeId, $pageId);

            return;
        }

        $isThisPage = $existing->getEntityType() === RewriteSync::ENTITY_TYPE
            && (int) $existing->getEntityId() === $pageId;

        if ($isThisPage) {
            return;
        }

        throw new LocalizedException(
            new Phrase(
                'The URL key "%1" is already used by a %2 in store view "%3". Pick another one.',
                [$urlKey, $this->describe($existing->getEntityType()), $this->storeName($storeId)]
            )
        );
    }

    /**
     * A disabled landing page has no rewrite but still owns its key, so it is looked up directly.
     */
    private function assertNoOtherPageHoldsIt(string $urlKey, int $storeId, int $pageId): void
    {
        if ($this->pages->findOtherPageUsingKey($urlKey, $storeId, $pageId) === null) {
            return;
        }

        throw new LocalizedException(
            new Phrase(
                'The URL key "%1" is already used by a %2 in store view "%3". Pick another one.',
                [$urlKey, $this->describe(RewriteSync::ENTITY_TYPE), $this->storeName($storeId)]
            )
        );
    }

    private function storeName(int $storeId): string
    {
        try {
            return (string) $this->storeRepository->getById($storeId)->getName();
        } catch (NoSuchEntityException) {
            return (string) $storeId;
        }
    }

    private function describe(string $entityType): Phrase|string
    {
        return match ($entityType) {
            'product' => __('product'),
            'category' => __('category'),
            'cms-page' => __('CMS page'),
            RewriteSync::ENTITY_TYPE => __('landing page'),
            default => $entityType,
        };
    }
}
