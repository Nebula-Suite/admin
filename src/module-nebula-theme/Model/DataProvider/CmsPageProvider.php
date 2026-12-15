<?php

declare(strict_types=1);

namespace Nebula\Theme\Model\DataProvider;

use Magento\Cms\Api\PageRepositoryInterface;
use Magento\Cms\Model\Page;
use Nebula\Component\Api\V1\DataProviderInterface;

class CmsPageProvider implements DataProviderInterface
{
    public function __construct(
        private readonly PageRepositoryInterface $pageRepository
    ) {
    }

    public function getData(array $config, array $params = []): array
    {
        $entityId = $params['entityId'] ?? null;

        if ($entityId === null) {
            return [];
        }

        /** @var Page $page */
        $page = $this->pageRepository->getById((int) $entityId);

        return array_merge($page->getData(), [
            'page_id' => $page->getId(),
            'title' => $page->getTitle(),
            'identifier' => $page->getIdentifier(),
            'is_active' => $page->isActive() ? '1' : '0',
            'store_id' => $page->getStoreId(),
            'content_heading' => $page->getContentHeading(),
            'content' => $page->getContent(),
            'meta_title' => $page->getMetaTitle(),
            'meta_keywords' => $page->getMetaKeywords(),
            'meta_description' => $page->getMetaDescription(),
            'page_layout' => $page->getPageLayout(),
        ]);
    }
}
