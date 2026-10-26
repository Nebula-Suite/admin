<?php

declare(strict_types=1);

namespace Nebula\Theme\Model\Quote;

use Magento\Catalog\Helper\Product\ConfigurationPool;
use Magento\Quote\Model\Quote\Item;

/**
 * What was chosen for a cart line, read the way core's cart reads it for the line's product type.
 */
class ItemOptions
{
    public function __construct(
        private readonly ConfigurationPool $configurationPool
    ) {
    }

    /**
     * @return list<array{label: string, value: string}>
     */
    public function forItem(Item $item): array
    {
        $options = [];
        foreach ($this->configurationPool->getByProductType((string) $item->getProductType())->getOptions($item) as $option) {
            // Core's values carry price markup for the storefront cart; the line shows them as text.
            $value = implode(', ', array_map(
                static fn ($part): string => trim(html_entity_decode(strip_tags((string) $part))),
                (array) ($option['print_value'] ?? $option['value'] ?? '')
            ));
            $options[] = ['label' => (string) ($option['label'] ?? ''), 'value' => $value];
        }

        return $options;
    }
}
