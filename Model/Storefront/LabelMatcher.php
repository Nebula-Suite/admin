<?php

declare(strict_types=1);

namespace Nebula\ProductLabel\Model\Storefront;

use Nebula\ProductLabel\Api\V1\Data\LabelInterface;
use Nebula\ProductLabel\Model\SourcePool;

/**
 * Decides which labels apply: first to a request (store view, customer group, time, surface), then
 * to a product. Pure, so every rule is unit tested without a store.
 *
 * A label here is the array ActiveLabels caches, not the entity.
 */
class LabelMatcher
{
    public function __construct(private readonly SourcePool $sourcePool)
    {
    }

    /**
     * The labels that can show in this request at all.
     *
     * @param array<int, array<string, mixed>> $labels
     * @param int $storeId
     * @param int $groupId
     * @param string $nowUtc Y-m-d H:i:s
     * @param string $surface listing or pdp
     * @return array<int, array<string, mixed>>
     */
    public function forContext(array $labels, int $storeId, int $groupId, string $nowUtc, string $surface): array
    {
        return array_values(array_filter(
            $labels,
            fn (array $label): bool => $this->inStore($label, $storeId)
                && $this->inGroup($label, $groupId)
                && $this->inWindow($label, $nowUtc)
                && in_array($surface, (array) ($label[LabelInterface::SURFACES] ?? []), true)
        ));
    }

    /**
     * Whether a label applies to one product, as its source decides. A source nobody registered
     * (the module that added it is off) matches nothing.
     *
     * @param array<string, mixed> $label
     * @param ProductFacts|null $facts null when no label in play needs them
     * @param int $productId
     * @return bool
     */
    public function matches(array $label, ?ProductFacts $facts, int $productId): bool
    {
        $source = (string) ($label[LabelInterface::SOURCE] ?? LabelInterface::SOURCE_MANUAL);

        return $this->sourcePool->matcher($source)?->matches($label, $facts, $productId) ?? false;
    }

    /**
     * Whether any of these labels needs product facts to be matched.
     *
     * @param array<int, array<string, mixed>> $labels
     * @return bool
     */
    public function needsFacts(array $labels): bool
    {
        foreach (array_unique(array_column($labels, LabelInterface::SOURCE)) as $source) {
            if ($this->sourcePool->matcher((string) $source)?->needsFacts()) {
                return true;
            }
        }

        return false;
    }

    /**
     * Whether a label's date window holds the given moment. Both ends are inclusive.
     *
     * @param array<string, mixed> $label
     * @param string $nowUtc
     * @return bool
     */
    public function inWindow(array $label, string $nowUtc): bool
    {
        $from = $label[LabelInterface::ACTIVE_FROM] ?? null;
        $to = $label[LabelInterface::ACTIVE_TO] ?? null;

        return ($from === null || $from === '' || (string) $from <= $nowUtc)
            && ($to === null || $to === '' || (string) $to >= $nowUtc);
    }

    /**
     * @param array<string, mixed> $label
     * @param int $storeId
     * @return bool
     */
    private function inStore(array $label, int $storeId): bool
    {
        $storeIds = array_map('intval', (array) ($label[LabelInterface::STORE_IDS] ?? []));

        return in_array(0, $storeIds, true) || in_array($storeId, $storeIds, true);
    }

    /**
     * @param array<string, mixed> $label
     * @param int $groupId
     * @return bool
     */
    private function inGroup(array $label, int $groupId): bool
    {
        $groupIds = array_map('intval', (array) ($label[LabelInterface::CUSTOMER_GROUP_IDS] ?? []));

        return $groupIds === [] || in_array($groupId, $groupIds, true);
    }
}
