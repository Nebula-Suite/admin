<?php

declare(strict_types=1);

namespace Nebula\Merchandiser\ViewModel;

use Magento\Backend\Model\UrlInterface;
use Magento\Framework\Data\Form\FormKey;
use Magento\Catalog\Model\Category;
use Magento\Framework\View\Element\Block\ArgumentInterface;
use Nebula\Merchandiser\Model\Assignment\Reader;
use Nebula\Merchandiser\Model\Config;

/**
 * The "Products in Category" tab on the category form, after the merchandiser
 * took the job away from it.
 *
 * The tab is now a **summary and a door**: the true assigned count, a short
 * read-only preview, and a button to the merchandiser route. It writes nothing.
 * That is not a convenience, it is the design — a tab that could write
 * assignments would have to carry them in the category form's POST, and that is
 * exactly the mechanism that deleted 247 of a category's 347 products on a
 * rename. See `docs/ai/knowledge/decisions/merchandiser-writes-a-diff.md`.
 *
 * Replaces `Nebula\Theme\ViewModel\CategoryProducts` for the
 * `category_products` snippet id via this module's `di.xml`. Removing this
 * module restores both the old binding and the old template, because the JSON
 * override goes with it.
 */
class CategoryTab implements ArgumentInterface
{
    public function __construct(
        private readonly Reader $reader,
        private readonly Config $config,
        private readonly UrlInterface $urlBuilder,
        private readonly FormKey $formKey
    ) {
    }

    /**
     * The session form key for the tab's own writes.
     *
     * Read from the form-key provider rather than off the block. `getFormKey()`
     * on a block is `DataObject::__call` unless the block happens to be
     * `Backend\Block\Template`, and the snippet renderer hands this template a
     * plain one — so the call returned null, the POST failed the form-key check,
     * Magento answered with a redirect, and the tab reported "Something went
     * wrong" for a reason nothing in the merchandiser could log. Taking it from
     * the provider does not care which block class renders the snippet.
     */
    public function getFormKey(): string
    {
        return (string) $this->formKey->getFormKey();
    }

    public function isEnabled(): bool
    {
        return $this->config->isEnabled();
    }

    /**
     * Read from `catalog_category_product`, so it is the real number rather
     * than however many rows a page happened to render.
     */
    public function getAssignedCount(?Category $category): int
    {
        return $this->hasCategory($category) ? $this->reader->count((int) $category->getId()) : 0;
    }

    /**
     * The first page, server-rendered so the tab is useful before Alpine boots.
     * The component takes over paging and filtering from there.
     *
     * The page size is the merchant's configured one, not a hard-coded preview
     * count. An earlier version showed a fixed eight rows with no pager, which
     * was a number picked out of the air: a category of 347 products is not
     * usefully summarised by eight of them, and there is no write risk in
     * letting someone page through a read-only list.
     *
     * @return array{items: list<array<string, mixed>>, total: int, page: int, pageSize: int}
     */
    public function getFirstPage(?Category $category): array
    {
        $pageSize = $this->config->pageSize();

        if (!$this->hasCategory($category)) {
            return ['items' => [], 'total' => 0, 'page' => 1, 'pageSize' => $pageSize];
        }

        $page = $this->reader->page(
            (int) $category->getId(),
            1,
            $pageSize,
            (int) $category->getStoreId()
        );

        return [
            'items' => $page['items'],
            'total' => $page['total'],
            'page' => $page['page'],
            'pageSize' => $page['pageSize'],
        ];
    }

    /**
     * The merchandiser, carrying the store scope the admin is already in so
     * the link does not silently drop them back to All Store Views.
     */
    public function getMerchandiserUrl(?Category $category): string
    {
        if (!$this->hasCategory($category)) {
            return '';
        }

        return $this->urlBuilder->getUrl('nebula/merchandiser/index', [
            'id' => (int) $category->getId(),
            'store' => (int) $category->getStoreId(),
        ]);
    }

    /**
     * @phpstan-assert-if-true !null $category
     */
    private function hasCategory(?Category $category): bool
    {
        return $category !== null && (int) $category->getId() > 0;
    }
}
