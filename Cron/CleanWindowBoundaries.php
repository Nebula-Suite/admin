<?php

declare(strict_types=1);

namespace Nebula\ProductLabel\Cron;

use Magento\Framework\FlagManager;
use Magento\Framework\Stdlib\DateTime\TimezoneInterface;
use Magento\Store\Model\ScopeInterface;
use Magento\Store\Model\StoreManagerInterface;
use Nebula\ProductLabel\Api\V1\Data\LabelInterface;
use Nebula\ProductLabel\Model\Cache\LabelCacheCleaner;
use Nebula\ProductLabel\Model\ResourceModel\Label as LabelResource;
use Nebula\ProductLabel\Model\Storefront\ActiveLabels;
use Nebula\ProductLabel\Model\Storefront\TextVariables;

/**
 * Cleans the pages whose labels changed because time passed, not because anyone saved.
 *
 * Two things change by themselves: a label's Show From or Show Until passes, and a day turns over
 * for a New label (a product's Set Product as New window is in days) or a text with {days_left}.
 * Block HTML already follows both through the card cache key; the full page cache only learns from
 * a tag clean, and this is that clean. A boundary is seen at most fifteen minutes late.
 */
class CleanWindowBoundaries
{
    private const FLAG = 'nebula_product_label_window_check';

    public function __construct(
        private readonly FlagManager $flagManager,
        private readonly LabelResource $resource,
        private readonly ActiveLabels $activeLabels,
        private readonly LabelCacheCleaner $cacheCleaner,
        private readonly StoreManagerInterface $storeManager,
        private readonly TimezoneInterface $timezone
    ) {
    }

    public function execute(): void
    {
        $now = new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
        $last = $this->flagManager->getFlagData(self::FLAG);

        // The first run has nothing to compare with; it only starts the clock.
        if (is_string($last) && $last !== '') {
            $this->cleanBetween($last, $now);
        }

        // Remembered only after the clean, so a clean that throws leaves its boundary for the next run.
        $this->flagManager->saveFlag(self::FLAG, $now->format('Y-m-d H:i:s'));
    }

    /**
     * @param string $last UTC moment of the previous run
     * @param \DateTimeImmutable $now
     * @return void
     */
    private function cleanBetween(string $last, \DateTimeImmutable $now): void
    {
        $everyProduct = false;
        $productIds = [];
        foreach ($this->resource->findWindowBoundaries($last, $now->format('Y-m-d H:i:s')) as $label) {
            if ($label['source'] === LabelInterface::SOURCE_MANUAL) {
                $productIds[] = $this->resource->lookupProductIds($label['label_id']);
            } else {
                $everyProduct = true;
            }
        }
        $productIds = array_merge([], ...$productIds);

        if (!$everyProduct && $this->dayTurnedOver(new \DateTimeImmutable($last, new \DateTimeZone('UTC')), $now)) {
            $everyProduct = $this->hasDateDependentLabel();
        }

        if ($everyProduct || $productIds !== []) {
            $this->cacheCleaner->clean($everyProduct, $productIds);
        }
    }

    /**
     * Whether a store view's date changed between the two moments, in any store view's timezone.
     *
     * @param \DateTimeImmutable $last
     * @param \DateTimeImmutable $now
     * @return bool
     */
    private function dayTurnedOver(\DateTimeImmutable $last, \DateTimeImmutable $now): bool
    {
        $zones = [];
        foreach ($this->storeManager->getStores() as $store) {
            $zones[] = (string) $this->timezone->getConfigTimezone(ScopeInterface::SCOPE_STORE, (string) $store->getId());
        }

        foreach (array_unique($zones) as $zone) {
            $timezone = new \DateTimeZone($zone);
            if ($last->setTimezone($timezone)->format('Y-m-d') !== $now->setTimezone($timezone)->format('Y-m-d')) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return bool
     */
    private function hasDateDependentLabel(): bool
    {
        foreach ($this->activeLabels->all() as $label) {
            if (
                $label[LabelInterface::SOURCE] === LabelInterface::SOURCE_NEW
                || TextVariables::dependsOnDate((string) $label[LabelInterface::TEXT])
            ) {
                return true;
            }
        }

        return false;
    }
}
