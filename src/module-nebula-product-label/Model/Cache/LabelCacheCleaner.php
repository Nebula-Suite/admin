<?php

declare(strict_types=1);

namespace Nebula\ProductLabel\Model\Cache;

use Magento\Catalog\Model\Product;
use Magento\Framework\App\CacheInterface;
use Magento\Framework\Event\ManagerInterface;
use Magento\Framework\Indexer\CacheContextFactory;
use Nebula\ProductLabel\Api\V1\Data\LabelInterface;
use Nebula\ProductLabel\Model\Storefront\ActiveLabels;

/**
 * Cleans the caches that show a label: the active label list, block HTML and the full page cache.
 *
 * A manual label is on the pages of its own products, so only their `cat_p_<id>` tags go. An
 * automatic label can be on any product, so it cleans `cat_p`, the tag every storefront page with a
 * product carries, and the label tag, which the product page's label block carries too because the
 * page itself has only its own `cat_p_<id>`. That is a wide clean, and the reason it happens only
 * when such a label changes.
 */
class LabelCacheCleaner
{
    public function __construct(
        private readonly CacheInterface $cache,
        private readonly CacheContextFactory $cacheContextFactory,
        private readonly ManagerInterface $eventManager
    ) {
    }

    /**
     * Clean for a label that changed from one stored state to another; null is no label.
     *
     * @param array{automatic: bool, product_ids: int[]}|null $before
     * @param array{automatic: bool, product_ids: int[]}|null $after
     * @return void
     */
    public function afterChange(?array $before, ?array $after): void
    {
        $automatic = ($before['automatic'] ?? false) || ($after['automatic'] ?? false);
        $productIds = array_merge($before['product_ids'] ?? [], $after['product_ids'] ?? []);

        $this->clean($automatic, $productIds);
    }

    /**
     * @param bool $everyProduct clean every page that shows a product
     * @param int[] $productIds clean the pages of these products
     * @return void
     */
    public function clean(bool $everyProduct, array $productIds): void
    {
        $context = $this->cacheContextFactory->create();
        $context->registerTags([LabelInterface::CACHE_TAG]);

        if ($everyProduct) {
            $context->registerTags([Product::CACHE_TAG]);
        } elseif ($productIds !== []) {
            $context->registerEntities(Product::CACHE_TAG, array_values(array_unique(array_map('intval', $productIds))));
        }

        $this->cache->clean($context->getIdentities());
        // An entry written before it was tagged survives a tag clean and would pin the old label list.
        $this->cache->remove(ActiveLabels::CACHE_ID);
        $this->eventManager->dispatch('clean_cache_by_tags', ['object' => $context]);
    }
}
