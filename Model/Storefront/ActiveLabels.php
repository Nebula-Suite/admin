<?php

declare(strict_types=1);

namespace Nebula\ProductLabel\Model\Storefront;

use Magento\Framework\App\CacheInterface;
use Magento\Framework\Serialize\Serializer\Json;
use Nebula\ProductLabel\Api\V1\Data\LabelInterface;
use Nebula\ProductLabel\Model\Label;
use Nebula\ProductLabel\Model\ResourceModel\Label\CollectionFactory;

/**
 * Every enabled label as plain arrays, from the cache, so a storefront request reads no label table.
 *
 * Store view, customer group and date window are applied per request by LabelMatcher, not here, so
 * one cache entry serves every store and the entry does not go stale when a window opens. The entry
 * carries the CACHE_TAG the repository cleans on every save and delete.
 */
class ActiveLabels
{
    private const CACHE_ID = 'nebula_product_label_active';

    /** @var array<int, array<string, mixed>>|null */
    private ?array $labels = null;

    private ?string $version = null;

    public function __construct(
        private readonly CollectionFactory $collectionFactory,
        private readonly CacheInterface $cache,
        private readonly Json $json
    ) {
    }

    /**
     * @return array<int, array<string, mixed>> in label id order
     */
    public function all(): array
    {
        if ($this->labels === null) {
            $cached = $this->cache->load(self::CACHE_ID);
            if (is_string($cached) && $cached !== '') {
                $this->labels = (array) $this->json->unserialize($cached);
            } else {
                $this->labels = $this->load();
                $this->cache->save($this->json->serialize($this->labels), self::CACHE_ID, [LabelInterface::CACHE_TAG]);
            }
        }

        return $this->labels;
    }

    /**
     * Changes whenever any enabled label changes, for cache keys of HTML that shows labels.
     *
     * @return string
     */
    public function version(): string
    {
        return $this->version ??= substr(hash('sha256', $this->json->serialize($this->all())), 0, 12);
    }

    /**
     * Ids of the enabled labels of one source.
     *
     * @param string $source
     * @return int[]
     */
    public function idsForSource(string $source): array
    {
        $ids = [];
        foreach ($this->all() as $label) {
            if ($label[LabelInterface::SOURCE] === $source) {
                $ids[] = (int) $label[LabelInterface::LABEL_ID];
            }
        }

        return $ids;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function load(): array
    {
        $collection = $this->collectionFactory->create();
        $collection->addFieldToFilter(LabelInterface::IS_ACTIVE, 1);
        $collection->setOrder(LabelInterface::LABEL_ID, 'ASC');

        $labels = [];
        /** @var Label $label */
        foreach ($collection as $label) {
            $labels[] = [
                LabelInterface::LABEL_ID => (int) $label->getLabelId(),
                LabelInterface::TYPE => $label->getType(),
                LabelInterface::TEXT => (string) $label->getText(),
                LabelInterface::IMAGE => (string) $label->getImage(),
                LabelInterface::TONE => $label->getTone(),
                LabelInterface::SHAPE => $label->getShape(),
                LabelInterface::POSITION => $label->getPosition(),
                LabelInterface::SURFACES => $label->getSurfaces(),
                LabelInterface::PRIORITY => $label->getPriority(),
                LabelInterface::ACTIVE_FROM => $label->getActiveFrom(),
                LabelInterface::ACTIVE_TO => $label->getActiveTo(),
                LabelInterface::SOURCE => $label->getSource(),
                LabelInterface::SALE_MIN_PERCENT => $label->getSaleMinPercent(),
                LabelInterface::STORE_IDS => $label->getStoreIds(),
                LabelInterface::CUSTOMER_GROUP_IDS => $label->getCustomerGroupIds(),
            ];
        }

        return $labels;
    }
}
