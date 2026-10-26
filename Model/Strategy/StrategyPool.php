<?php

declare(strict_types=1);

namespace Nebula\Merchandiser\Model\Strategy;

use Magento\Framework\Exception\LocalizedException;
use Nebula\Merchandiser\Api\V1\OrderStrategyInterface;

/**
 * The registry of ordering strategies, filled through `di.xml`.
 *
 * The free package registers `manual`. Nebula Pro adds its own entries with a
 * `di.xml` of its own, which is the whole of the integration: no plugin, no
 * licence check, no conditional in this class.
 *
 * The pool also polices the contract. A strategy that drops or duplicates a
 * product would write a category that quietly lost products, which is the exact
 * failure this whole feature exists to stop happening, so {@see order()}
 * verifies the result is a permutation and refuses it otherwise.
 */
class StrategyPool
{
    /** @var array<string, OrderStrategyInterface> */
    private array $strategies = [];

    /**
     * @param array<string, OrderStrategyInterface> $strategies
     * @throws LocalizedException
     */
    public function __construct(array $strategies = [])
    {
        foreach ($strategies as $key => $strategy) {
            if (!$strategy instanceof OrderStrategyInterface) {
                throw new LocalizedException(
                    __('Merchandiser strategy "%1" does not implement OrderStrategyInterface.', (string) $key)
                );
            }
            $this->strategies[$strategy->getCode()] = $strategy;
        }
    }

    public function has(string $code): bool
    {
        return isset($this->strategies[$code]);
    }

    /**
     * @throws LocalizedException
     */
    public function get(string $code): OrderStrategyInterface
    {
        if (!isset($this->strategies[$code])) {
            throw new LocalizedException(__('Unknown merchandising strategy "%1".', $code));
        }

        return $this->strategies[$code];
    }

    /**
     * Codes and labels for the toolbar, manual first.
     *
     * @return array<string, string>
     */
    public function options(): array
    {
        $options = [];
        if (isset($this->strategies[ManualStrategy::CODE])) {
            $options[ManualStrategy::CODE] = $this->strategies[ManualStrategy::CODE]->getLabel();
        }
        foreach ($this->strategies as $code => $strategy) {
            if ($code !== ManualStrategy::CODE) {
                $options[$code] = $strategy->getLabel();
            }
        }

        return $options;
    }

    /**
     * Run a strategy and verify it returned a permutation of what it was given.
     *
     * @param list<int> $productIds
     * @return list<int>
     * @throws LocalizedException
     */
    public function order(string $code, array $productIds, int $categoryId, int $storeId): array
    {
        $ordered = array_values($this->get($code)->order($productIds, $categoryId, $storeId));

        $before = $productIds;
        $after = $ordered;
        sort($before);
        sort($after);

        if ($before !== $after) {
            throw new LocalizedException(
                __(
                    'Merchandising strategy "%1" returned %2 products for %3 and was refused.',
                    $code,
                    count($ordered),
                    count($productIds)
                )
            );
        }

        return $ordered;
    }
}
