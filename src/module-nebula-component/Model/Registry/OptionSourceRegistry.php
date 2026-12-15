<?php

declare(strict_types=1);

namespace Nebula\Component\Model\Registry;

use Magento\Framework\Data\OptionSourceInterface;
use Nebula\Component\Api\V1\OptionSourceRegistryInterface;

/**
 * @api
 */
class OptionSourceRegistry extends AbstractRegistry implements OptionSourceRegistryInterface
{
    public function get(string $alias): object
    {
        return $this->resolve($alias);
    }

    protected function registryLabel(): string
    {
        return 'option source';
    }

    /**
     * Accepts \Magento\Framework\Data\OptionSourceInterface, or any object exposing
     * `toOptionArray()`.
     *
     * The interface post-dates a large part of Magento's option sources, and the
     * ones forms actually need are mostly older: EAV `AbstractSource` subclasses
     * (Tax\…\Source\Customer, Catalog\Category\Attribute\Source\Page),
     * `Data\Collection` sources (Customer Group, Order Status) and plain
     * `Option\ArrayInterface` sources (Config\Source\Locale, Design\Robots,
     * Theme\Label, Watermark\Position). Requiring the interface meant those could
     * only be used by writing the FQCN into the JSON, which bypasses the registry
     * altogether via OptionSourceResolver::resolveFqcn() — and that method already
     * applies exactly this rule. FilterOptionSourceRegistry has always applied it too.
     *
     * Rejecting them here therefore bought no safety: it only made the alias
     * registry unusable for most real sources and pushed callers onto the
     * unregistered FQCN path.
     */
    protected function assertInstance(string $alias, string $className, object $instance): void
    {
        if ($instance instanceof OptionSourceInterface) {
            return;
        }

        if (method_exists($instance, 'toOptionArray')) {
            return;
        }

        throw new \Magento\Framework\Exception\LocalizedException(
            __(
                'Option source alias "%1" resolves to %2, which neither implements %3 nor exposes toOptionArray().',
                $alias,
                $className,
                OptionSourceInterface::class
            )
        );
    }
}
