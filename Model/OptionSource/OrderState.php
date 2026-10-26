<?php

declare(strict_types=1);

namespace Nebula\Theme\Model\OptionSource;

use Magento\Framework\Data\OptionSourceInterface;
use Magento\Sales\Model\Order\Config as OrderConfig;

/**
 * Order state option source for the "Assign Status to State" form. Wraps
 * {@see OrderConfig::getStates()} (which the stock Assign form uses) and
 * converts its `code => label` map into the `{value, label}` option array the
 * Nebula select field expects. Referenced by FQCN from
 * sales_order_status_assign.json — no alias registration needed.
 */
class OrderState implements OptionSourceInterface
{
    public function __construct(
        private readonly OrderConfig $orderConfig
    ) {
    }

    /**
     * @return array<int, array{value: string, label: string}>
     */
    public function toOptionArray(): array
    {
        $result = [];
        foreach ($this->orderConfig->getStates() as $code => $label) {
            $result[] = ['value' => (string) $code, 'label' => (string) $label];
        }

        return $result;
    }
}
