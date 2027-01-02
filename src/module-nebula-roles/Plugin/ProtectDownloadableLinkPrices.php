<?php

declare(strict_types=1);

namespace Nebula\Roles\Plugin;

use Magento\Catalog\Api\ProductRepositoryInterface;
use Magento\Catalog\Model\Product;
use Magento\Downloadable\Api\Data\LinkInterface;
use Magento\Downloadable\Api\LinkRepositoryInterface;
use Magento\Framework\Exception\AuthorizationException;
use Nebula\Roles\Model\DownloadableLinkPriceCheck;

/**
 * Asks for the price permission when one downloadable link is saved or deleted on its own.
 */
class ProtectDownloadableLinkPrices
{
    public function __construct(
        private readonly DownloadableLinkPriceCheck $check,
        private readonly ProductRepositoryInterface $productRepository
    ) {
    }

    /**
     * @return null
     * @throws AuthorizationException
     */
    public function beforeSave(
        LinkRepositoryInterface $subject,
        mixed $sku,
        LinkInterface $link,
        mixed $isGlobalScopeContent = true
    ): ?array {
        if ($this->check->isRestricted()) {
            $this->check->assertUnchanged([$link], $isGlobalScopeContent ? 0 : $this->websiteOf((string) $sku));
        }

        return null;
    }

    /**
     * @return null
     * @throws AuthorizationException
     */
    public function beforeDelete(LinkRepositoryInterface $subject, mixed $id): ?array
    {
        if ($this->check->isRestricted()) {
            $this->check->assertRemovable([(int) $id]);
        }

        return null;
    }

    /** Core writes to the website of the instance the repository holds, so this asks for the same one. */
    private function websiteOf(string $sku): int
    {
        /** @var Product $product */
        $product = $this->productRepository->get($sku, true);

        return (int) $product->getStore()->getWebsiteId();
    }
}
