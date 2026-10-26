<?php

declare(strict_types=1);

namespace Nebula\LandingPage\Model\UrlRewrite;

use Magento\Framework\Exception\AlreadyExistsException;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Phrase;
use Magento\UrlRewrite\Model\UrlPersistInterface;
use Magento\UrlRewrite\Service\V1\Data\UrlRewrite;
use Magento\UrlRewrite\Service\V1\Data\UrlRewriteFactory;
use Nebula\LandingPage\Api\V1\Data\LandingPageInterface;
use Nebula\LandingPage\Model\StoreUrlKey;
use Nebula\LandingPage\Model\TargetStoreIds;

/**
 * Keeps url_rewrite in step with a landing page's URL key, per assigned store view.
 *
 * url_rewrite rather than a custom router: rewrites compose with the canonical URL and the
 * sitemap, and a router does not.
 *
 * One row per concrete store view, each with that view's own URL key, which is also why the
 * collision check runs per store.
 */
class RewriteSync
{
    public const ENTITY_TYPE = 'nebula-landing-page';

    public function __construct(
        private readonly UrlPersistInterface $urlPersist,
        private readonly UrlRewriteFactory $urlRewriteFactory,
        private readonly TargetStoreIds $targetStoreIds,
        private readonly RewriteCollisionCheck $collisionCheck,
        private readonly StoreUrlKey $storeUrlKey
    ) {
    }

    /**
     * Rewrite rows for this page in every store view it is assigned to, replacing whatever it had
     * before. A disabled page keeps no rows at all, so its URL stops resolving immediately rather
     * than serving a 404 from inside the controller.
     *
     * @throws LocalizedException when another entity already claims the request path
     */
    public function sync(LandingPageInterface $page): void
    {
        $pageId = (int) $page->getPageId();
        $urlKey = (string) $page->getUrlKey();

        if ($pageId <= 0 || $urlKey === '') {
            return;
        }

        // Every store is checked BEFORE anything is deleted. The check used to live inside the
        // build loop below, after remove() had already dropped the page's rows, so a collision
        // left the page with no rewrites at all: the admin saw "pick another one" and the page
        // stopped resolving. A partial apply is worse than a refusal, and it looked like a refusal.
        $this->assertSyncable($page);

        $this->remove($pageId);

        if (!$page->getIsActive()) {
            return;
        }

        $rewrites = [];
        foreach ($this->targetStoreIds->for($page) as $storeId) {
            $rewrites[] = $this->rewrite($pageId, $storeId, $this->storeUrlKey->for($page, $storeId));
        }

        if ($rewrites === []) {
            return;
        }

        try {
            $this->urlPersist->replace($rewrites);
        } catch (AlreadyExistsException $e) {
            throw new LocalizedException(
                new Phrase('The URL key "%1" is already in use. Pick another one.', [$urlKey]),
                $e
            );
        }
    }

    /**
     * Every store view this page would claim is free, or throw.
     *
     * Separate from sync() so the repository can refuse the save BEFORE the entity row is written.
     * Without that the entity keeps a url_key whose rewrite was never created, which is a page that
     * exists in the grid and 404s on the storefront.
     *
     * @throws LocalizedException when another entity already claims the request path
     */
    public function assertSyncable(LandingPageInterface $page): void
    {
        $pageId = (int) $page->getPageId();
        $urlKey = (string) $page->getUrlKey();

        // A disabled page is checked too: otherwise it saves a taken key and only fails on enable.
        if ($urlKey === '') {
            return;
        }

        foreach ($this->targetStoreIds->for($page) as $storeId) {
            $this->collisionCheck->assertFree($this->storeUrlKey->for($page, $storeId), $storeId, $pageId);
        }
    }

    /**
     * Add this page's rewrite for one store view, leaving its rows in every other view alone.
     *
     * For a store view created after the page was saved. A colliding key is skipped rather than
     * thrown: the store view already exists, so refusing here would block creating it.
     *
     * @return bool false when the page does not route there (disabled, no key) or the path is taken
     */
    public function syncStoreView(LandingPageInterface $page, int $storeId): bool
    {
        $pageId = (int) $page->getPageId();
        $urlKey = $this->storeUrlKey->for($page, $storeId);

        if ($pageId <= 0 || $urlKey === '' || $storeId <= 0 || !$page->getIsActive()) {
            return false;
        }

        try {
            $this->collisionCheck->assertFree($urlKey, $storeId, $pageId);
            $this->urlPersist->replace([$this->rewrite($pageId, $storeId, $urlKey)]);
        } catch (LocalizedException | AlreadyExistsException) {
            return false;
        }

        return true;
    }

    public function remove(int $pageId): void
    {
        $this->urlPersist->deleteByData([
            UrlRewrite::ENTITY_ID => $pageId,
            UrlRewrite::ENTITY_TYPE => self::ENTITY_TYPE,
        ]);
    }

    private function rewrite(int $pageId, int $storeId, string $urlKey): UrlRewrite
    {
        return $this->urlRewriteFactory->create()
            ->setEntityType(self::ENTITY_TYPE)
            ->setEntityId($pageId)
            ->setStoreId($storeId)
            ->setRequestPath($urlKey)
            ->setTargetPath('nebula_landing/page/view/id/' . $pageId)
            ->setIsAutogenerated(1)
            ->setRedirectType(0);
    }
}
