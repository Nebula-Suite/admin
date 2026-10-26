<?php

declare(strict_types=1);

namespace Nebula\LandingPage\Model\Selection;

use Magento\Framework\App\RequestInterface;
use Nebula\Component\Api\V1\SelectionSourceInterface;
use Nebula\LandingPage\Api\V1\Data\LandingPageInterface;
use Nebula\LandingPage\Model\ResourceModel\LandingPage\Collection;
use Nebula\LandingPage\Model\ResourceModel\LandingPage\CollectionFactory;

/**
 * Landing pages as pickable items, for the hub field on the landing page form.
 *
 * Registered as `nebula_landing_page` in the same registry the product picker uses, so the hub
 * field is the generic selection component configured differently and not a second picker.
 *
 * The stored value is the page id, not the URL key, because a hub is a relation between two rows
 * and a merchant renaming a URL key must not silently empty the hub that names it. That is the
 * opposite of the product field on the same form, which stores SKUs deliberately: a SKU survives
 * a product being deleted and recreated, where a landing page has a foreign key to lean on.
 */
class LandingPageSource implements SelectionSourceInterface
{
    /**
     * The page currently open in the form, which must not offer itself.
     *
     * The search endpoint forwards the picker's `search_params` as query params and nothing else,
     * so this is how the snippet tells the source which page is asking. The entity and the resource
     * model both drop a self-reference anyway; excluding it here is what stops the merchant picking
     * a chip that then disappears on save with no explanation.
     */
    private const EXCLUDE_PARAM = 'exclude_page_id';

    public function __construct(
        private readonly CollectionFactory $collectionFactory,
        private readonly RequestInterface $request
    ) {
    }

    public function getAclResource(): string
    {
        return 'Nebula_LandingPage::manage';
    }

    /**
     * @param array<int, string|int> $values page ids
     * @return array<int, array<string, mixed>>
     */
    public function resolve(array $values): array
    {
        $ids = $this->pageIds($values);

        if ($ids === []) {
            return [];
        }

        $collection = $this->collectionFactory->create();
        $collection->addFieldToFilter(LandingPageInterface::PAGE_ID, ['in' => $ids]);

        return $this->rows($collection);
    }

    /**
     * @param array<int, string|int> $exclude
     * @return array<int, array<string, mixed>>
     */
    public function search(string $query, int $page, int $pageSize, array $exclude): array
    {
        $collection = $this->collectionFactory->create();

        // An empty or one-character query browses, matching the product picker.
        if (strlen($query) >= 2) {
            $collection->addFieldToFilter(
                [LandingPageInterface::TITLE, LandingPageInterface::URL_KEY],
                [['like' => '%' . $query . '%'], ['like' => '%' . $query . '%']]
            );
        }

        $excludeIds = $this->pageIds($exclude);
        $currentPageId = (int) $this->request->getParam(self::EXCLUDE_PARAM, 0);
        if ($currentPageId > 0) {
            $excludeIds[] = $currentPageId;
        }

        if ($excludeIds !== []) {
            $collection->addFieldToFilter(LandingPageInterface::PAGE_ID, ['nin' => $excludeIds]);
        }

        $collection->setOrder(LandingPageInterface::TITLE, 'ASC');
        $collection->setPageSize($pageSize);
        $collection->setCurPage(max(1, $page));

        return $this->rows($collection);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function rows(Collection $collection): array
    {
        $rows = [];

        foreach ($collection as $page) {
            /** @var LandingPageInterface $page */
            $rows[] = [
                'page_id' => (int) $page->getPageId(),
                'title' => (string) $page->getTitle(),
                'url_key' => (string) $page->getUrlKey(),
                'status' => $page->getIsActive() ? (string) __('Enabled') : (string) __('Disabled'),
            ];
        }

        return $rows;
    }

    /**
     * @param array<int, string|int> $values
     * @return int[]
     */
    private function pageIds(array $values): array
    {
        $ids = array_map('intval', $values);

        return array_values(array_unique(array_filter($ids, static fn (int $id): bool => $id > 0)));
    }
}
