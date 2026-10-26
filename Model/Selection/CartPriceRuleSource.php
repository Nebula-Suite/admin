<?php

declare(strict_types=1);

namespace Nebula\Theme\Model\Selection;

use Magento\Backend\Model\UrlInterface;
use Magento\SalesRule\Model\ResourceModel\Coupon\CollectionFactory as CouponCollectionFactory;
use Magento\SalesRule\Model\ResourceModel\Rule\CollectionFactory;
use Magento\SalesRule\Model\Rule;
use Nebula\Component\Api\V1\SelectionSourceInterface;

/**
 * Cart price rules, by rule name or by coupon code, under `sales_rule`.
 *
 * A merchant is handed a code, never a rule name. "Why isn't H20 working" is the question, and
 * answering it today means opening the rules grid and guessing which rule owns that code.
 *
 * A CODE IS NEVER ON THE RULE. `salesrule` has no `code` column in Magento 2 — every code, whether
 * the rule's own single coupon or one of thousands it generated, is a row in `salesrule_coupon`,
 * distinguished only by `is_primary`. So a code search cannot be a filter on the rule collection at
 * all; it is a lookup in the coupon table that yields rule ids. Anything that tries to match
 * `salesrule.code` is describing Magento 1.
 *
 * The lookup is bounded. A prefix like "SUMMER" can match tens of thousands of generated codes
 * belonging to a handful of rules, and only the rule ids are wanted.
 */
class CartPriceRuleSource implements SelectionSourceInterface
{
    /** Ceiling on coupon rows read per term; only their distinct rule ids are used. */
    private const COUPON_LOOKUP_LIMIT = 500;

    public function __construct(
        private readonly CollectionFactory $collectionFactory,
        private readonly CouponCollectionFactory $couponCollectionFactory,
        private readonly UrlInterface $urlBuilder
    ) {
    }

    /** `Magento\SalesRule\Controller\Adminhtml\Promo\Quote`, which its Edit action inherits. */
    public function getAclResource(): string
    {
        return 'Magento_SalesRule::quote';
    }

    /**
     * @param array<int, string|int> $exclude rule ids
     * @return array<int, array<string, mixed>>
     */
    public function search(string $query, int $page, int $pageSize, array $exclude): array
    {
        $collection = $this->collectionFactory->create();
        $connection = $collection->getConnection();

        // Each term is satisfied by the rule's name OR by one of its coupons, so the two are ORed
        // within a term and the terms are ANDed, as in every other source.
        //
        // Written against the select rather than through addFieldToFilter, because the rule
        // collection OVERRIDES that method to intercept a `website_ids` field name. Its contract is
        // one field at a time, and the multi-column array form other collections accept is not part
        // of it. Both values are quoted by the adapter.
        foreach ($this->terms($query) as $term) {
            $clauses = ['main_table.name LIKE ' . $connection->quote('%' . $term . '%')];

            $ruleIds = $this->ruleIdsByCouponCode($term);
            if ($ruleIds !== []) {
                $clauses[] = $connection->quoteInto('main_table.rule_id IN (?)', $ruleIds);
            }

            $collection->getSelect()->where(implode(' OR ', $clauses));
        }

        $excludeIds = $this->ids($exclude);
        if ($excludeIds !== []) {
            $collection->addFieldToFilter('rule_id', ['nin' => $excludeIds]);
        }

        $collection->setOrder('rule_id', 'DESC');
        $collection->setPageSize($pageSize);
        $collection->setCurPage(max(1, $page));

        return $this->rows($collection);
    }

    /**
     * @param array<int, string|int> $values rule ids
     * @return array<int, array<string, mixed>>
     */
    public function resolve(array $values): array
    {
        $ids = $this->ids($values);
        if ($ids === []) {
            return [];
        }

        $collection = $this->collectionFactory->create();
        $collection->addFieldToFilter('rule_id', ['in' => $ids]);

        return $this->rows($collection);
    }

    /**
     * Distinct rule ids owning a coupon whose code matches. Covers the rule's own coupon and its
     * generated ones alike, because both are rows in the same table.
     *
     * @return array<int, int>
     */
    private function ruleIdsByCouponCode(string $term): array
    {
        $coupons = $this->couponCollectionFactory->create();
        $coupons->addFieldToFilter('code', ['like' => '%' . $term . '%']);
        $coupons->setPageSize(self::COUPON_LOOKUP_LIMIT);
        $coupons->setCurPage(1);

        $ids = [];
        foreach ($coupons as $coupon) {
            $ids[] = (int) $coupon->getData('rule_id');
        }

        return array_values(array_unique(array_filter($ids, static fn (int $id): bool => $id > 0)));
    }

    /**
     * The code shown on each row, keyed by rule id.
     *
     * One query for the whole page rather than `getPrimaryCoupon()` per rule, which is a query
     * each. `is_primary` is the rule's own fixed code; a rule that generates codes has none.
     *
     * @param array<int, int> $ruleIds
     * @return array<int, string>
     */
    private function primaryCodes(array $ruleIds): array
    {
        if ($ruleIds === []) {
            return [];
        }

        $coupons = $this->couponCollectionFactory->create();
        $coupons->addFieldToFilter('rule_id', ['in' => $ruleIds]);
        $coupons->addFieldToFilter('is_primary', 1);

        $codes = [];
        foreach ($coupons as $coupon) {
            $codes[(int) $coupon->getData('rule_id')] = (string) $coupon->getData('code');
        }

        return $codes;
    }

    /**
     * @param \Magento\SalesRule\Model\ResourceModel\Rule\Collection $collection
     * @return array<int, array<string, mixed>>
     */
    private function rows($collection): array
    {
        $rules = [];
        foreach ($collection as $rule) {
            $rules[] = $rule;
        }

        $codes = $this->primaryCodes(array_map(
            static fn ($rule): int => (int) $rule->getData('rule_id'),
            $rules
        ));

        $rows = [];
        foreach ($rules as $rule) {
            $id = (int) $rule->getData('rule_id');
            $code = $codes[$id] ?? '';
            $inactive = !$rule->getData('is_active');

            $rows[] = [
                'id' => $id,
                'name' => (string) $rule->getData('name'),
                'code' => $code,
                'is_active' => !$inactive,
                'meta' => implode(' · ', array_filter([
                    $this->couponLabel($rule, $code),
                    $inactive ? (string) __('Inactive') : '',
                ])),
                'url' => $this->urlBuilder->getUrl('sales_rule/promo_quote/edit', ['id' => $id]),
            ];
        }

        return $rows;
    }

    /**
     * What to say about the rule's coupon.
     *
     * A rule with no fixed code is not an error and is not blank: it either generates codes or uses
     * none at all, and saying which explains why the code the merchant typed is not on the row.
     *
     * @param \Magento\Framework\DataObject $rule
     */
    private function couponLabel($rule, string $code): string
    {
        if ($code !== '') {
            return $code;
        }

        return match ((int) $rule->getData('coupon_type')) {
            Rule::COUPON_TYPE_AUTO => (string) __('Auto-generated coupons'),
            Rule::COUPON_TYPE_NO_COUPON => (string) __('No coupon'),
            default => '',
        };
    }

    /**
     * @return array<int, string>
     */
    private function terms(string $query): array
    {
        $parts = preg_split('/\s+/u', trim($query)) ?: [];

        return array_values(array_filter($parts, static fn (string $t): bool => $t !== ''));
    }

    /**
     * @param array<int, string|int> $values
     * @return array<int, int>
     */
    private function ids(array $values): array
    {
        $ids = array_map('intval', $values);

        return array_values(array_unique(array_filter($ids, static fn (int $id): bool => $id > 0)));
    }
}
