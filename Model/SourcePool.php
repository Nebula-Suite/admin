<?php

declare(strict_types=1);

namespace Nebula\ProductLabel\Model;

use Nebula\ProductLabel\Model\Source\SourceMatcherInterface;

/**
 * The sources a label may be saved with, registered in di.xml so another module can add its own.
 *
 * A source decides which products carry the label, through its matcher. Free registers manual, new,
 * sale and out of stock; nebula-pro adds conditions. Also the option source of the form select and
 * the grid filter, so a registered source shows up in both without touching their JSON.
 */
class SourcePool
{
    /**
     * @param array<string, SourceMatcherInterface> $sources source code, as stored in the label's source column
     */
    public function __construct(private readonly array $sources = [])
    {
    }

    /**
     * Every registered source code, in registration order.
     *
     * @return string[]
     */
    public function codes(): array
    {
        return array_map('strval', array_keys($this->sources));
    }

    /**
     * The matcher of a source, or null for a code nobody registered (the module that added it is off).
     *
     * @param string $code
     * @return SourceMatcherInterface|null
     */
    public function matcher(string $code): ?SourceMatcherInterface
    {
        return $this->sources[$code] ?? null;
    }

    /**
     * Load what every matcher needs for these products.
     *
     * @param int[] $productIds
     * @return void
     */
    public function prefetch(array $productIds): void
    {
        foreach ($this->sources as $matcher) {
            $matcher->prefetch($productIds);
        }
    }

    /**
     * @return array<int, array{value: string, label: \Magento\Framework\Phrase}>
     */
    public function toOptionArray(): array
    {
        $options = [];
        foreach ($this->sources as $code => $matcher) {
            $options[] = ['value' => (string) $code, 'label' => __($matcher->label())];
        }

        return $options;
    }
}
