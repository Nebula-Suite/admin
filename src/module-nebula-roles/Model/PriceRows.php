<?php

declare(strict_types=1);

namespace Nebula\Roles\Model;

use Magento\Framework\DataObject;

/**
 * Reduces tier, custom option and bundle item prices to `key => [amount, type]` rows, so that what a save
 * carries can be compared with what is stored, whether it arrives as arrays or as data objects.
 *
 * Option and bundle items without an amount are left out: adding or removing one changes no price.
 */
class PriceRows
{
    /**
     * @param array<int, array<string, mixed>> $tierPrices the product's `tier_price` data
     * @return array<string, array{0: mixed, 1: string}>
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
                ? [$percent, 'percent']
                : [$price['price'] ?? null, 'fixed'];
        }

        return $rows;
    }

    /**
     * @param array<int, object> $options custom options; their values are arrays when built from the form
     * @return array<string, array{0: mixed, 1: string}>
     */
    public function customOptions(array $options): array
    {
        $rows = [];

        foreach ($options as $index => $option) {
            $optionId = $option->getOptionId() ?: 'new' . $index;
            $this->add($rows, (string) $optionId, $option->getPrice(), $option->getPriceType());

            // An option built from the product form still holds its values as plain data.
            $values = $option->getValues() ?: ($option instanceof DataObject ? $option->getData('values') : null);

            foreach ($values ?? [] as $valueIndex => $value) {
                [$valueId, $amount, $type] = is_array($value)
                    ? [$value['option_type_id'] ?? null, $value['price'] ?? null, $value['price_type'] ?? null]
                    : [$value->getOptionTypeId(), $value->getPrice(), $value->getPriceType()];

                $this->add($rows, $optionId . '.' . ($valueId ?: 'new' . $valueIndex), $amount, $type);
            }
        }

        return $rows;
    }

    /**
     * @param array<int, \Magento\Bundle\Api\Data\OptionInterface> $options
     * @return array<string, array{0: mixed, 1: string}>
     */
    public function bundleItems(array $options): array
    {
        $rows = [];

        foreach ($options as $optionIndex => $option) {
            foreach ($option->getProductLinks() ?? [] as $linkIndex => $link) {
                $key = $link->getId() ?: 'new' . $optionIndex . '.' . $linkIndex;
                $this->add($rows, (string) $key, $link->getPrice(), $link->getPriceType());
            }
        }

        return $rows;
    }

    /**
     * @param array<string, array{0: mixed, 1: string}> $new
     * @param array<string, array{0: mixed, 1: string}> $stored
     * @return bool true when saving $new would not change a price
     */
    public function same(array $new, array $stored): bool
    {
        if (array_diff_key($new, $stored) !== [] || array_diff_key($stored, $new) !== []) {
            return false;
        }

        foreach ($new as $key => [$amount, $type]) {
            if ($type !== $stored[$key][1] || !ValueComparator::same($amount, $stored[$key][0])) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param array<string, array{0: mixed, 1: string}> $rows
     */
    private function add(array &$rows, string $key, mixed $amount, mixed $type): void
    {
        if ($amount === null || $amount === '' || (is_numeric($amount) && (float) $amount === 0.0)) {
            return;
        }

        // Bundle items say 0 or 1 where custom options say fixed or percent.
        $rows[$key] = [$amount, in_array($type, [null, '', 0, '0', 'fixed'], true) ? 'fixed' : 'percent'];
    }
}
