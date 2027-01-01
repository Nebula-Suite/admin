<?php

declare(strict_types=1);

namespace Nebula\Roles\Model;

use Magento\Framework\App\ResourceConnection;

/**
 * Compares custom options with the stored ones, whose prices can differ per store view.
 */
class CustomOptionPriceCheck
{
    public function __construct(
        private readonly PriceRows $priceRows,
        private readonly ResourceConnection $resource
    ) {
    }

    /**
     * @param object[] $new
     * @param object[] $stored
     * @return bool true when saving $new in place of $stored changes or removes a price, at any store view
     */
    public function changesPrice(array $new, array $stored): bool
    {
        if (!$this->priceRows->same($this->priceRows->customOptions($new), $this->priceRows->customOptions($stored))) {
            return true;
        }

        $kinds = $this->priceRows->customOptionKinds($stored);
        $removed = array_diff_assoc($kinds, $this->priceRows->customOptionKinds($new));

        return $removed !== [] && array_intersect(array_keys($removed), $this->pricedKeys($stored)) !== [];
    }

    /**
     * @param object[] $options
     * @return string[] keys as PriceRows gives them
     */
    private function pricedKeys(array $options): array
    {
        $ids = array_map(static fn (object $option): int => (int) $option->getOptionId(), $options);
        $connection = $this->resource->getConnection();

        $optionIds = $connection->fetchCol(
            $connection->select()
                ->from($this->resource->getTableName('catalog_product_option_price'), ['option_id'])
                ->where('option_id IN (?)', $ids)
                ->where('price <> 0')
        );
        $values = $connection->fetchPairs(
            $connection->select()
                ->from(
                    ['value' => $this->resource->getTableName('catalog_product_option_type_value')],
                    ['option_type_id', 'option_id']
                )
                ->join(
                    ['price' => $this->resource->getTableName('catalog_product_option_type_price')],
                    'price.option_type_id = value.option_type_id',
                    []
                )
                ->where('value.option_id IN (?)', $ids)
                ->where('price.price <> 0')
        );

        $keys = array_map(strval(...), $optionIds);
        foreach ($values as $valueId => $optionId) {
            $keys[] = $optionId . '.' . $valueId;
        }

        return $keys;
    }
}
