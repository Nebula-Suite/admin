<?php

declare(strict_types=1);

namespace Nebula\LandingPage\Model\Source;

use Magento\Catalog\Model\ResourceModel\Category\CollectionFactory as CategoryCollectionFactory;
use Magento\Cms\Model\ResourceModel\Page\CollectionFactory as CmsPageCollectionFactory;
use Magento\Framework\Data\OptionSourceInterface;
use Nebula\LandingPage\Model\WindowRedirect;

/**
 * CMS pages and categories a page can send shoppers to outside its campaign window.
 *
 * CMS pages carry their identifier, because the same title often exists once per store view.
 * Categories are labelled by their path below the root, so two "Sale" categories under different
 * parents stay apart. Whether a target is usable in a given store view is decided at request time
 * by WindowRedirect, not here.
 */
class RedirectTarget implements OptionSourceInterface
{
    public function __construct(
        private readonly CmsPageCollectionFactory $cmsPages,
        private readonly CategoryCollectionFactory $categories
    ) {
    }

    /**
     * @return array<int, array{value: string, label: string}>
     */
    public function toOptionArray(): array
    {
        return [...$this->cmsPageOptions(), ...$this->categoryOptions()];
    }

    /**
     * @return array<int, array{value: string, label: string}>
     */
    private function cmsPageOptions(): array
    {
        $collection = $this->cmsPages->create()
            ->addFieldToSelect(['page_id', 'title', 'identifier'])
            ->setOrder('title', 'ASC');

        $options = [];
        foreach ($collection as $page) {
            $options[] = [
                'value' => WindowRedirect::TARGET_CMS_PAGE . ':' . (int) $page->getId(),
                'label' => (string) __(
                    'Page: %1 (%2)',
                    (string) $page->getData('title'),
                    (string) $page->getData('identifier')
                ),
            ];
        }

        return $options;
    }

    /**
     * @return array<int, array{value: string, label: string}>
     */
    private function categoryOptions(): array
    {
        $collection = $this->categories->create()
            ->addAttributeToSelect('name')
            ->addFieldToFilter('level', ['gteq' => 2])
            ->setOrder('path', 'ASC');

        $names = [];
        foreach ($collection as $category) {
            $names[(int) $category->getId()] = (string) $category->getName();
        }

        $options = [];
        foreach ($collection as $category) {
            $trail = array_filter(array_map(
                static fn (string $id): string => $names[(int) $id] ?? '',
                explode('/', (string) $category->getPath())
            ));
            $options[] = [
                'value' => WindowRedirect::TARGET_CATEGORY . ':' . (int) $category->getId(),
                'label' => (string) __('Category: %1', implode(' / ', $trail)),
            ];
        }

        return $options;
    }
}
