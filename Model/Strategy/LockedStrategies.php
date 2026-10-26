<?php

declare(strict_types=1);

namespace Nebula\Merchandiser\Model\Strategy;

use Magento\Framework\App\Config\ScopeConfigInterface;

/**
 * Strategies the toolbar lists without being able to run: shown as disabled
 * options with a tag, never selectable, never in the pool.
 *
 * This module fills nothing in. Another module registers entries through
 * `di.xml`, together with the tag and the config flag that switches them off.
 * An entry whose code the pool holds is dropped, so installing the module that
 * provides a strategy replaces its locked option with the real one.
 *
 * Listing a code here does not make it runnable: {@see StrategyPool::order()}
 * still refuses any code the pool does not hold.
 */
class LockedStrategies
{
    /**
     * @param array<string, string|\Stringable> $strategies code => label
     * @param string|\Stringable $tag short text shown beside each label
     * @param string $enabledFlag config path that must be set for any entry to show, '' for always
     */
    public function __construct(
        private readonly StrategyPool $pool,
        private readonly ScopeConfigInterface $scopeConfig,
        private readonly array $strategies = [],
        private readonly string|\Stringable $tag = '',
        private readonly string $enabledFlag = ''
    ) {
    }

    /**
     * Codes and labels to list as disabled, in registration order.
     *
     * @return array<string, string>
     */
    public function options(): array
    {
        if ($this->enabledFlag !== '' && !$this->scopeConfig->isSetFlag($this->enabledFlag)) {
            return [];
        }

        $options = [];
        foreach ($this->strategies as $code => $label) {
            if (!$this->pool->has((string) $code)) {
                $options[(string) $code] = (string) $label;
            }
        }

        return $options;
    }

    /**
     * The text shown beside each locked label.
     */
    public function getTag(): string
    {
        return (string) $this->tag;
    }
}
