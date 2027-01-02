<?php

declare(strict_types=1);

namespace Nebula\Roles\Model;

use Magento\Catalog\Model\Product\Option;
use Magento\Framework\DataObject;

/**
 * Reduces tier, custom option and bundle item prices to `key => [amount, type, subject]` rows, so that what a
 * save carries can be compared with what is stored, whether it arrives as arrays or as data objects. The
 * subject is what the price is for: the product in a bundle item, the kind of a custom option.
 *
 * New option and bundle items without an amount are left out: adding one changes no price. Stored ones
 * are kept, because an id that is not among them belongs to another product.
 */
class PriceRows
{
    /** Product attributes that decide which prices count: a bundle's own price, and whether links cost extra. */
    public const PRICE_MODES = ['price_type', 'links_purchased_separately'];

    private const NO_PRICE = [null, 'fixed', ''];

    /**
     * @param array<int, array<string, mixed>> $tierPrices the product's `tier_price` data
     * @return array<string, array{0: mixed, 1: string, 2: string}>
     */
    public function tierPrices(array $tierPrices): array
    {
        $rows = [];

        foreach ($tierPrices as $price) {
            if (!empty($price['delete'])) {
                continue;
            }

            $key = implode('|', [
                (int) ($price['website_id'] ?? 0),
                (int) ($price['cust_group'] ?? 0),
                (float) ($price['price_qty'] ?? 0),
            ]);
            $percent = $price['percentage_value'] ?? null;

            $rows[$key] = is_numeric($percent)
                ? [$percent, 'percent', '']
                : [$price['price'] ?? null, 'fixed', ''];
        }

        return $rows;
    }

    /**
     * @param array<int, object> $options custom options; their values are arrays when built from the form
     * @return array<string, array{0: mixed, 1: string, 2: string}>
     */
    public function customOptions(array $options): array
    {
        $rows = [];

        foreach ($options as $index => $option) {
            $optionId = $option->getOptionId() ?: 'new' . $index;
            $kind = $this->kind($option);
            $this->add(
                $rows,
                (string) $optionId,
                $option->getPrice(),
                $option->getPriceType(),
                $kind,
                (bool) $option->getOptionId()
            );

            foreach ($this->optionValues($option) as $valueIndex => $value) {
                [$valueId, $amount, $type] = is_array($value)
                    ? [$value['option_type_id'] ?? null, $value['price'] ?? null, $value['price_type'] ?? null]
                    : [$value->getOptionTypeId(), $value->getPrice(), $value->getPriceType()];

                $key = $optionId . '.' . ($valueId ?: 'new' . $valueIndex);
                $this->add($rows, $key, $amount, $type, $kind, (bool) $valueId);
            }
        }

        return $rows;
    }

    /**
     * @param array<int, object> $options custom options, as for customOptions()
     * @return array<int|string, string> the kind of every option and value that has an id
     */
    public function customOptionKinds(array $options): array
    {
        $kinds = [];

        foreach ($options as $option) {
            $optionId = (string) $option->getOptionId();
            $kind = $this->kind($option);
            $kinds[$optionId] = $kind;

            foreach ($this->optionValues($option) as $value) {
                $valueId = is_array($value) ? $value['option_type_id'] ?? '' : $value->getOptionTypeId();
                $kinds[$optionId . '.' . $valueId] = $kind;
            }
        }

        return $kinds;
    }

    /**
     * @param array<int, \Magento\Bundle\Api\Data\OptionInterface> $options
     * @param bool $priced false when the bundle takes its prices from the products in it
     * @return array<string, array{0: mixed, 1: string, 2: string}>
     */
    public function bundleItems(array $options, bool $priced = true): array
    {
        $rows = [];

        foreach ($options as $optionIndex => $option) {
            foreach ($option->getProductLinks() ?? [] as $linkIndex => $link) {
                $key = $link->getId() ?: 'new' . $optionIndex . '.' . $linkIndex;
                $this->addBundleItem($rows, (string) $key, $link, $priced ? $link->getPrice() : null);
            }
        }

        return $rows;
    }

    /**
     * @return array<string, array{0: mixed, 1: string, 2: string}>
     */
    public function bundleItem(object $link): array
    {
        $rows = [];
        $this->addBundleItem($rows, (string) ($link->getId() ?: 'new'), $link, $link->getPrice());

        return $rows;
    }

    /**
     * @param object[] $new bundle links
     * @param object[] $stored bundle links
     * @return int[] ids of the stored items that get another product
     */
    public function itemsWithAnotherProduct(array $new, array $stored): array
    {
        $skus = [];
        foreach ($stored as $link) {
            $skus[(int) $link->getId()] = (string) $link->getSku();
        }

        $ids = [];
        foreach ($new as $link) {
            $id = (int) $link->getId();
            if (isset($skus[$id]) && strcasecmp($skus[$id], (string) $link->getSku()) !== 0) {
                $ids[] = $id;
            }
        }

        return $ids;
    }

    /**
     * Core saves the entries of one option one after the other, so none of them says what is left in the end.
     *
     * @param object[] $options custom options, as for customOptions()
     */
    public function repeatsCustomOption(array $options): bool
    {
        $valueIds = [];
        foreach ($options as $option) {
            foreach ($this->optionValues($option) as $value) {
                $valueIds[] = is_array($value) ? $value['option_type_id'] ?? null : $value->getOptionTypeId();
            }
        }

        return $this->repeats(array_map(static fn (object $option): mixed => $option->getOptionId(), $options))
            || $this->repeats($valueIds);
    }

    /**
     * @param \Magento\Bundle\Api\Data\OptionInterface[] $options
     */
    public function repeatsBundleOption(array $options): bool
    {
        $links = array_map(
            static fn (object $option): array => array_values($option->getProductLinks() ?? []),
            array_values($options)
        );

        return $this->repeats(array_map(static fn (object $option): mixed => $option->getOptionId(), $options))
            || $this->repeatsBundleItem(array_merge(...$links));
    }

    /**
     * @param object[] $links bundle links
     */
    public function repeatsBundleItem(array $links): bool
    {
        return $this->repeats(array_map(static fn (object $link): mixed => $link->getId(), $links));
    }

    /**
     * @param array<int|string, mixed> $ids of stored rows, empty for a new one
     */
    private function repeats(array $ids): bool
    {
        $ids = array_filter(array_map(intval(...), $ids));

        return count($ids) !== count(array_unique($ids));
    }

    /**
     * @param array<string, array{0: mixed, 1: string, 2: string}> $rows
     */
    private function hasPrice(array $rows): bool
    {
        return array_filter($rows, static fn (array $row): bool => $row !== self::NO_PRICE) !== [];
    }

    /**
     * @param array<string, array{0: mixed, 1: string, 2: string}> $new
     * @param array<string, array{0: mixed, 1: string, 2: string}> $stored
     * @return bool true when saving $new would not change a price
     */
    public function same(array $new, array $stored): bool
    {
        if (array_diff_key($new, $stored) !== [] || $this->hasPrice(array_diff_key($stored, $new))) {
            return false;
        }

        foreach ($new as $key => [$amount, $type, $subject]) {
            if (
                $type !== $stored[$key][1]
                || $subject !== $stored[$key][2]
                || !ValueComparator::same($amount, $stored[$key][0])
            ) {
                return false;
            }
        }

        return true;
    }

    private function kind(object $option): string
    {
        return (string) ($option instanceof Option ? $option->getGroupByType() : $option->getType());
    }

    /**
     * An option built from the product form still holds its values as plain data.
     *
     * @return array<int, array<string, mixed>|object>
     */
    private function optionValues(object $option): array
    {
        return $option->getValues() ?: ($option instanceof DataObject ? $option->getData('values') : null) ?? [];
    }

    /**
     * @param array<string, array{0: mixed, 1: string, 2: string}> $rows
     */
    private function addBundleItem(array &$rows, string $key, object $link, mixed $amount): void
    {
        $sku = strtolower((string) $link->getSku());
        $this->add($rows, $key, $amount, $link->getPriceType(), $sku, (bool) $link->getId());
    }

    /**
     * @param array<string, array{0: mixed, 1: string, 2: string}> $rows
     */
    private function add(
        array &$rows,
        string $key,
        mixed $amount,
        mixed $type,
        string $subject,
        bool $identified
    ): void {
        if ($amount === null || $amount === '' || (is_numeric($amount) && (float) $amount === 0.0)) {
            if ($identified) {
                $rows[$key] = self::NO_PRICE;
            }

            return;
        }

        // Bundle items say 0 or 1 where custom options say fixed or percent.
        $rows[$key] = [$amount, in_array($type, [null, '', 0, '0', 'fixed'], true) ? 'fixed' : 'percent', $subject];
    }
}
