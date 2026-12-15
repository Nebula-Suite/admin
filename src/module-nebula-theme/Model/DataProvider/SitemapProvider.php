<?php

declare(strict_types=1);

namespace Nebula\Theme\Model\DataProvider;

use Magento\Sitemap\Model\SitemapFactory;
use Nebula\Component\Api\V1\DataProviderInterface;

/**
 * Loads a sitemap record into the NebulaForm fields. Field keys match the stock
 * save controller params, so the converted form posts to the stock
 * adminhtml/sitemap/save unchanged.
 */
class SitemapProvider implements DataProviderInterface
{
    public function __construct(
        private readonly SitemapFactory $sitemapFactory
    ) {
    }

    /**
     * @param array<string, mixed> $config
     * @param array<string, mixed> $params
     * @return array<string, mixed>
     */
    public function getData(array $config, array $params = []): array
    {
        $entityId = $params['entityId'] ?? null;

        if ($entityId === null) {
            return [];
        }

        $sitemap = $this->sitemapFactory->create()->load((int) $entityId);

        if (!$sitemap->getId()) {
            return [];
        }

        return [
            'sitemap_id' => $sitemap->getId(),
            'sitemap_filename' => $sitemap->getSitemapFilename(),
            'sitemap_path' => $sitemap->getSitemapPath(),
            'store_id' => $sitemap->getStoreId(),
        ];
    }
}
