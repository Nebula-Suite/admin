<?php

declare(strict_types=1);

namespace Nebula\ProductLabel\Model;

use Nebula\ProductLabel\Api\V1\Data\LabelInterface;

/**
 * The positions a label may be saved with, registered in di.xml so another module can add its own.
 *
 * Free registers the four image corners; nebula-pro adds the other image cells and the text
 * positions. Also the option source of the form select, so a registered position shows up there
 * without touching its JSON. A stored position nobody registers (the module that added it is off)
 * falls back to the first corner on the storefront.
 */
class PositionPool
{
    /**
     * @param array<string, string> $positions position code, as stored in the label's position column, to its admin label
     */
    public function __construct(private readonly array $positions = [])
    {
    }

    /**
     * Every registered position code, in registration order.
     *
     * @return string[]
     */
    public function codes(): array
    {
        return array_map('strval', array_keys($this->positions));
    }

    /**
     * The position a label shows at: its own when registered, otherwise the first corner.
     *
     * @param string $code
     * @return string
     */
    public function resolve(string $code): string
    {
        return isset($this->positions[$code]) ? $code : LabelInterface::POSITION_TOP_START;
    }

    /**
     * The admin label of a position, or the code itself for one nobody registered.
     *
     * @param string $code
     * @return string
     */
    public function label(string $code): string
    {
        return (string) ($this->positions[$code] ?? $code);
    }

    /**
     * @return array<int, array{value: string, label: \Magento\Framework\Phrase}>
     */
    public function toOptionArray(): array
    {
        $options = [];
        foreach ($this->positions as $code => $label) {
            $options[] = ['value' => (string) $code, 'label' => __($label)];
        }

        return $options;
    }
}
