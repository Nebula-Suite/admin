<?php

declare(strict_types=1);

namespace Nebula\Component\Model;

use Nebula\Component\Api\V1\FilterOptionSourceRegistryInterface;
use Nebula\Component\Api\V1\OptionSourceRegistryInterface;

/**
 * Resolves option-source **aliases** (as declared in grid/form JSON) into a
 * flat `value => label` map or a full option array.
 *
 * Aliases are looked up first in the registries (see
 * {@see \Nebula\Component\Api\V1\OptionSourceRegistryInterface} and
 * {@see \Nebula\Component\Api\V1\FilterOptionSourceRegistryInterface}).
 *
 * As of NebulaUiBridge V2 (Slice 1, 2026-04-30), an FQCN-shaped alias (any
 * string containing a backslash) that is not registered falls back to
 * \Magento\Framework\ObjectManagerInterface::create($alias). This unblocks the
 * bridge from emitting `filterOptionsSource: "Magento\\...\\Options"` for
 * components whose option-source classes have not been wrapped behind a
 * Nebula alias yet. The fallback only succeeds when the resolved object is a
 * \Magento\Framework\Data\OptionSourceInterface or exposes a `toOptionArray()`
 * method.
 *
 * Used by {@see \Nebula\Grid\Model\ColumnLoader} for `filterOptionsSource`
 * and by {@see \Nebula\Form\Block\Form} for `optionsSource`.
 */
class OptionSourceResolver
{
    public function __construct(
        private readonly OptionSourceRegistryInterface $optionSourceRegistry,
        private readonly FilterOptionSourceRegistryInterface $filterOptionSourceRegistry,
        private readonly \Magento\Framework\ObjectManagerInterface $objectManager
    ) {
    }

    /**
     * Resolve a filter alias to a `value => label` map. Filter sources are
     * looked up in the permissive registry first (to tolerate sources that
     * predate \Magento\Framework\Data\OptionSourceInterface), falling back to
     * the strict options registry, then to ObjectManager FQCN instantiation.
     *
     * @return array<string, string>
     */
    public function toLabelMap(string $alias): array
    {
        $source = $this->resolveFilter($alias);

        if ($source === null) {
            return [];
        }

        $map = [];
        $this->collectLabelMap($source->toOptionArray(), $map);

        return $map;
    }

    /**
     * Flatten an option array into a `value => label` map, recursing into
     * nested option groups whose `value` is itself an array. Magento's store
     * tree nests store views under website/group headers this way, so a
     * top-level-only pass would drop every actual store view; recursion keeps
     * them. Leaf labels are trimmed of the tree-indentation whitespace vendor
     * sources add. Flat `[{value,label}]` lists are unaffected.
     *
     * @param iterable<mixed> $options
     * @param array<string, string> $map
     */
    private function collectLabelMap(iterable $options, array &$map): void
    {
        $options = is_array($options) ? $options : iterator_to_array($options, true);

        // Flat `[value => label]` map, the older `Option\ArrayInterface` style
        // (e.g. PayPal transaction events, newsletter queue status). A standard
        // option source returns a *list* of `{value,label}`; a non-list
        // (associative) array here means value => label pairs, so read the keys
        // as values. Nested store-tree levels are lists, so they still recurse.
        if ($options !== [] && !array_is_list($options)) {
            foreach ($options as $value => $label) {
                if (is_array($label) || $value === '') {
                    continue;
                }
                $map[(string) $value] = (string) $label;
            }
            return;
        }

        foreach ($options as $option) {
            if (!is_array($option)) {
                if ($option !== '' && $option !== null) {
                    $map[(string) $option] = (string) $option;
                }
                continue;
            }

            $value = $option['value'] ?? '';

            if (is_array($value)) {
                $this->collectLabelMap($value, $map);
                continue;
            }

            if ($value === '') {
                continue;
            }

            // Store-tree labels carry leading indentation as regular spaces
            // AND non-breaking spaces ( ); strip both so the flat filter/
            // display value reads cleanly ("Default Store View").
            $label = (string) ($option['label'] ?? '');
            $map[(string) $value] = (string) preg_replace('/^[\s\x{00A0}]+|[\s\x{00A0}]+$/u', '', $label);
        }
    }

    /**
     * Resolve an option-source alias to a row list. Each row at minimum
     * carries `value` and `label`. Tree-shaped sources may additionally
     * include:
     *   - `depth` (int): indent level for tree rendering.
     *   - `group` (bool): if true, the row is a non-selectable header.
     *   - `disabled` (bool): leaf rendered but not toggleable.
     *
     * Rows whose `value` is `null` are kept ONLY when `group` is true; that's
     * the convention Magento uses for headers in nested option lists.
     *
     * @return list<array{value: ?string, label: string, depth?: int, group?: bool, disabled?: bool, all?: bool}>
     */
    public function toOptionArray(string $alias, string $method = 'toOptionArray'): array
    {
        $source = $this->resolveOption($alias);

        if ($source === null) {
            return [];
        }

        try {
            $options = $source->$method();
        } catch (\Throwable) {
            return [];
        }

        if (!is_iterable($options)) {
            return [];
        }

        $result = [];
        $this->collectRows($options, $result, 0);

        return $result;
    }

    /**
     * Walk one level of a source's output into flat rows, recursing into the
     * nested vendor shape.
     *
     * The nested shape is Magento's optgroup convention: a row whose `value`
     * is an *array* is a header, and that array holds its children. The store
     * ladder is the common producer — `System\Store::getStoreValuesForForm()`
     * returns website headers with `value => []` and store-group headers whose
     * `value` is the list of their store views.
     *
     * This used to be dropped, with a comment that flat consumers could not
     * represent it. They can: `group` and `depth` are already part of the row
     * shape and both the select and multiselect templates render them as
     * indented, non-selectable headers. Dropping instead produced an *empty*
     * select — and an empty required select on the store group, store view,
     * search term and URL rewrite forms, each of which then could not be
     * saved at all. A capability lost in conversion, invisible because the
     * page still rendered.
     *
     * @param iterable<mixed> $options
     * @param list<array<string, mixed>> $result
     */
    private function collectRows(iterable $options, array &$result, int $depth): void
    {
        foreach ($options as $option) {
            if (!is_array($option)) {
                // Scalar source row — { 'a' => 'A' } isn't normally yielded by
                // OptionSourceInterface but tolerate it for legacy sources.
                if ($option === '' || $option === null) {
                    continue;
                }
                $result[] = ['value' => (string) $option, 'label' => (string) $option];
                continue;
            }

            $value = $option['value'] ?? null;
            $isGroup = (bool) ($option['group'] ?? false);
            $label = $this->cleanLabel((string) ($option['label'] ?? ''));

            if (is_array($value)) {
                // A header. Vendor indents its labels with non-breaking spaces;
                // `depth` carries the same information without baking presentation
                // into the label, so the renderer does not indent twice.
                $result[] = ['value' => null, 'label' => $label, 'depth' => $depth, 'group' => true];
                $this->collectRows($value, $result, $depth + 1);
                continue;
            }

            // Leaves require a non-empty value; group headers are allowed null.
            if (!$isGroup && ($value === null || $value === '')) {
                continue;
            }

            $row = [
                'value' => $value === null ? null : (string) $value,
                'label' => $label,
            ];

            // A source that states its own depth is trusted over the nesting we
            // walked — `nebula.store.view` compacts single-group websites and
            // would otherwise be re-indented against its intent.
            if (array_key_exists('depth', $option) && is_int($option['depth'])) {
                $row['depth'] = $option['depth'];
            } elseif ($depth > 0) {
                $row['depth'] = $depth;
            }
            if ($isGroup) {
                $row['group'] = true;
            }
            if (!empty($option['disabled'])) {
                $row['disabled'] = true;
            }
            if (!empty($option['all'])) {
                // "Select all" sentinel — exclusive vs every other leaf.
                $row['all'] = true;
            }

            $result[] = $row;
        }
    }

    /**
     * Vendor tree labels arrive padded with non-breaking spaces to fake an
     * indent. Strip both kinds of leading and trailing whitespace so the label
     * is the name and `depth` is the indent.
     */
    private function cleanLabel(string $label): string
    {
        return (string) preg_replace('/^[\s\x{00A0}]+|[\s\x{00A0}]+$/u', '', $label);
    }

    private function resolveOption(string $alias): ?object
    {
        if ($alias === '') {
            return null;
        }

        if ($this->optionSourceRegistry->has($alias)) {
            return $this->optionSourceRegistry->get($alias);
        }

        // Permissive fallback: some sources (e.g. System\Store) are shared between
        // option and filter-option use cases and may only be registered in the
        // permissive filter registry.
        if ($this->filterOptionSourceRegistry->has($alias)) {
            return $this->filterOptionSourceRegistry->get($alias);
        }

        // Bridge fallback (V2 Slice 1): fully-qualified class name that
        // bypasses the alias registry. Only used when the bridge emits an FQCN
        // because no alias was registered for the source.
        if (\str_contains($alias, '\\')) {
            return $this->resolveFqcn($alias);
        }

        return $this->optionSourceRegistry->get($alias); // throws UnknownAliasException
    }

    private function resolveFilter(string $alias): ?object
    {
        if ($alias === '') {
            return null;
        }

        if ($this->filterOptionSourceRegistry->has($alias)) {
            return $this->filterOptionSourceRegistry->get($alias);
        }

        if ($this->optionSourceRegistry->has($alias)) {
            return $this->optionSourceRegistry->get($alias);
        }

        if (\str_contains($alias, '\\')) {
            return $this->resolveFqcn($alias);
        }

        return $this->filterOptionSourceRegistry->get($alias); // throws UnknownAliasException
    }

    /**
     * Try to instantiate $fqcn via ObjectManager. Returns the instance only
     * when it implements \Magento\Framework\Data\OptionSourceInterface or
     * exposes a public `toOptionArray()` method. Any throwable degrades to
     * null — bridge resolution must never crash a render.
     */
    private function resolveFqcn(string $fqcn): ?object
    {
        try {
            $instance = $this->objectManager->create($fqcn);
        } catch (\Throwable) {
            return null;
        }

        if ($instance instanceof \Magento\Framework\Data\OptionSourceInterface) {
            return $instance;
        }

        if (\is_object($instance) && \method_exists($instance, 'toOptionArray')) {
            return $instance;
        }

        return null;
    }
}
