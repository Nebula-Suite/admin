<?php

declare(strict_types=1);

namespace Nebula\Component\Api\V1;

/**
 * Reference type alias → resolver, for the `references` map in a component definition.
 *
 * Empty in this package by design. Bind a resolver per type in `etc/di.xml`:
 *
 * <type name="Nebula\Component\Model\Registry\ReferenceResolverRegistry">
 *     <arguments>
 *         <argument name="bindings" xsi:type="array">
 *             <item name="catalog_category" xsi:type="string">Vendor\Module\Model\Reference\Category</item>
 *         </argument>
 *     </arguments>
 * </type>
 *
 * @api
 */
interface ReferenceResolverRegistryInterface
{
    public function register(string $alias, string $className): void;

    /**
     * @throws \Nebula\Component\Exception\UnknownAliasException
     */
    public function get(string $alias): ReferenceResolverInterface;

    public function has(string $alias): bool;

    /**
     * @return array<string, string> type alias → resolver class name
     */
    public function all(): array;
}
