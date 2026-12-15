<?php

declare(strict_types=1);

namespace Nebula\Component\Api\V1;

/**
 * Translates between an id as a component stores it and a key that survives leaving the install.
 *
 * One resolver owns one entity kind. It is registered under a type alias in
 * {@see \Nebula\Component\Api\V1\ReferenceResolverRegistryInterface}, and a component
 * names that alias in its `references` map. Export calls toKey(), import calls toId().
 *
 * A resolver only ever deals in ids and keys. Where a field holds a list, the caller
 * normalises each item to its id first — the product and category pickers store a list item
 * either as a bare id or as an object carrying one, and that tolerance belongs in the caller
 * rather than in every resolver.
 *
 * No resolver ships in this package. The contract is free so a component in any module can
 * declare a reference; the resolvers ship with whatever consumes them.
 *
 * @api
 */
interface ReferenceResolverInterface
{
    /**
     * The stable keys this resolver understands, e.g. ['identifier'] or ['url_key', 'path'].
     *
     * `nebula:lint` reads this to reject a component declaring a `match` the resolver
     * cannot honour, rather than letting the mismatch surface as an unresolvable
     * reference on the target install.
     *
     * @return list<string>
     */
    public function getSupportedMatches(): array;

    /**
     * Id as stored in the node → the stable key named by `$match`.
     *
     * @param int|string $id
     * @param string $match one of getSupportedMatches()
     * @return string|null null when the entity no longer exists, which the caller reports
     *                     rather than writing an unresolvable key into the export
     */
    public function toKey(int|string $id, string $match): ?string;

    /**
     * Stable key → the id it has on this install.
     *
     * @param string $key
     * @param string $match one of getSupportedMatches()
     * @return int|string|null null when nothing on this install matches, which the caller
     *                         reports rather than writing a dangling id into the node
     */
    public function toId(string $key, string $match): int|string|null;
}
