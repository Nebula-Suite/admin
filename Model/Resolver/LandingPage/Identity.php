<?php

declare(strict_types=1);

namespace Nebula\LandingPage\Model\Resolver\LandingPage;

use Magento\Framework\GraphQl\Query\Resolver\IdentityInterface;
use Nebula\LandingPage\Api\V1\Data\LandingPageInterface;

/**
 * Tags a cached `nebulaLandingPage` response with the page's own tag, the one a page save
 * already cleans for the full page cache.
 */
class Identity implements IdentityInterface
{
    /**
     * @param array<string, mixed> $resolvedData
     * @return string[]
     */
    public function getIdentities(array $resolvedData): array
    {
        $pageId = (int) ($resolvedData['page_id'] ?? 0);

        return $pageId > 0 ? [LandingPageInterface::CACHE_TAG . '_' . $pageId] : [];
    }
}
