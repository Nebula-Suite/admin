<?php

declare(strict_types=1);

namespace Nebula\LandingPage\Model;

use Magento\Catalog\Api\CategoryRepositoryInterface;
use Magento\Catalog\Model\Category;
use Magento\Cms\Api\PageRepositoryInterface;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Framework\UrlInterface;
use Magento\Store\Model\StoreManagerInterface;
use Nebula\LandingPage\Api\V1\Data\LandingPageInterface;

/**
 * Where a page sends shoppers while it is outside its campaign window.
 *
 * A target that cannot be shown in this store view (deleted, disabled, assigned elsewhere) yields
 * no URL, so the page falls back to not found rather than redirecting into another dead end.
 */
class WindowRedirect
{
    public const TARGET_CMS_PAGE = 'cms_page';
    public const TARGET_CATEGORY = 'category';

    public function __construct(
        private readonly PageRepositoryInterface $cmsPages,
        private readonly CategoryRepositoryInterface $categories,
        private readonly StoreManagerInterface $storeManager,
        private readonly UrlInterface $url
    ) {
    }

    /**
     * Whether a value has the stored target shape.
     *
     * @param string $target
     * @return bool
     */
    public static function isTarget(string $target): bool
    {
        return preg_match('/^(' . self::TARGET_CMS_PAGE . '|' . self::TARGET_CATEGORY . '):[1-9]\d*$/', $target) === 1;
    }

    /**
     * The absolute URL to send shoppers to, or null when the page has no usable redirect.
     *
     * @param LandingPageInterface $page
     * @param int $storeId
     * @return string|null
     */
    public function urlFor(LandingPageInterface $page, int $storeId): ?string
    {
        $target = (string) $page->getWindowRedirectTarget();
        if ($page->getWindowRedirectType() === null || !self::isTarget($target)) {
            return null;
        }

        [$kind, $id] = explode(':', $target);

        try {
            return $kind === self::TARGET_CMS_PAGE
                ? $this->cmsPageUrl((int) $id, $storeId)
                : $this->categoryUrl((int) $id, $storeId);
        } catch (NoSuchEntityException) {
            return null;
        }
    }

    /**
     * @param int $pageId
     * @param int $storeId
     * @return string|null
     * @throws NoSuchEntityException
     */
    private function cmsPageUrl(int $pageId, int $storeId): ?string
    {
        $cmsPage = $this->cmsPages->getById($pageId);
        if (!$cmsPage->isActive()) {
            return null;
        }

        $stores = array_map('intval', (array) $cmsPage->getData('store_id'));
        if (!in_array(0, $stores, true) && !in_array($storeId, $stores, true)) {
            return null;
        }

        return $this->url->getUrl(null, ['_direct' => (string) $cmsPage->getIdentifier()]);
    }

    /**
     * @param int $categoryId
     * @param int $storeId
     * @return string|null
     * @throws NoSuchEntityException
     */
    private function categoryUrl(int $categoryId, int $storeId): ?string
    {
        $category = $this->categories->get($categoryId, $storeId);
        if (!$category instanceof Category || !$category->getIsActive()) {
            return null;
        }

        $rootId = (int) $this->storeManager->getStore($storeId)->getRootCategoryId();
        if (!in_array((string) $rootId, explode('/', (string) $category->getPath()), true)) {
            return null;
        }

        return $category->getUrl();
    }
}
