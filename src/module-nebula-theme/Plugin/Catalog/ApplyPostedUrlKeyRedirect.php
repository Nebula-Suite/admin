<?php

declare(strict_types=1);

namespace Nebula\Theme\Plugin\Catalog;

use Magento\Catalog\Model\Product;
use Magento\CatalogUrlRewrite\Model\Product\CurrentUrlRewritesRegenerator;
use Magento\Framework\App\RequestInterface;
use Nebula\Theme\Model\Product\UrlKeyRedirectConfig;

/**
 * Lets the product form's "Create Permanent Redirect for old URL" box decide, where core ignores it.
 *
 * Only for the product being saved, and only when the form posted the box. A save without it keeps core's
 * behaviour, the store's `catalog/seo/save_rewrites_history`.
 */
class ApplyPostedUrlKeyRedirect
{
    public function __construct(
        private readonly RequestInterface $request,
        private readonly UrlKeyRedirectConfig $config
    ) {
    }

    /**
     * @param CurrentUrlRewritesRegenerator $subject
     * @param callable $proceed
     * @param int $storeId
     * @param Product $product
     * @param mixed ...$rest
     * @return array<int, mixed>
     * @SuppressWarnings(PHPMD.UnusedFormalParameter)
     */
    public function aroundGenerate(
        CurrentUrlRewritesRegenerator $subject,
        callable $proceed,
        $storeId,
        Product $product,
        ...$rest
    ): array {
        $posted = ((array) ($this->request->getPost('product') ?? []))['url_key_create_redirect'] ?? null;

        if ($posted === null || (int) $this->request->getParam('id') !== (int) $product->getId()) {
            return $proceed($storeId, $product, ...$rest);
        }

        return $this->config->withChoice((bool) $posted, static fn () => $proceed($storeId, $product, ...$rest));
    }
}
