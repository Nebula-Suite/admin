<?php

declare(strict_types=1);

namespace Nebula\Theme\Model\Source;

use Magento\Framework\Data\OptionSourceInterface;
use Magento\Framework\View\Element\Block\ArgumentInterface;
use Magento\Search\Ui\Component\Listing\Column\Scope\Options as ScopeOptions;

/**
 * The synonym group scope ladder, flattened into Nebula's tree-row shape.
 *
 * Core's source nests: a website's `value` is the array of its store groups,
 * whose `value` is in turn the array of its store views, and only the leaves
 * carry a real value — the `website_id:store_id` pair `Synonyms\Save` splits on
 * a colon. Nebula's select cannot render a nested `value`, so this walks the
 * structure into flat rows with `depth` and `group`, exactly as
 * {@see StoreView} does for the plain store ladder. Website and store-group
 * rows become non-selectable headers; the "All Websites" and "All Store Views"
 * rows are real, selectable scopes and stay.
 *
 * Wrapping core's source rather than rebuilding the query keeps the scope
 * vocabulary in one place: whatever core decides a scope is, this reshapes.
 */
class SynonymScope implements OptionSourceInterface, ArgumentInterface
{
    public function __construct(
        private readonly ScopeOptions $scopeOptions
    ) {
    }

    /**
     * @return list<array{value: ?string, label: string, depth: int, group?: bool}>
     */
    public function toOptionArray(): array
    {
        return $this->walk($this->scopeOptions->toOptionArray(), 0);
    }

    /**
     * @param iterable<mixed> $options
     * @return list<array{value: ?string, label: string, depth: int, group?: bool}>
     */
    private function walk(iterable $options, int $depth): array
    {
        $rows = [];

        foreach ($options as $option) {
            if (!is_array($option)) {
                continue;
            }

            // Core indents its labels with literal spaces, which HTML collapses.
            // The depth carries the hierarchy instead, so strip them.
            $label = trim((string) ($option['label'] ?? ''));
            $value = $option['value'] ?? null;

            if (is_array($value)) {
                $rows[] = ['value' => null, 'label' => $label, 'depth' => $depth, 'group' => true];
                $rows = array_merge($rows, $this->walk($value, $depth + 1));
                continue;
            }

            $rows[] = ['value' => (string) $value, 'label' => $label, 'depth' => $depth];
        }

        return $rows;
    }
}
