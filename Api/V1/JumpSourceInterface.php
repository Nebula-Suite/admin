<?php

declare(strict_types=1);

namespace Nebula\Component\Api\V1;

/**
 * Optional second face of a {@see SelectionSourceInterface}: exact lookups for the Cmd-K jump.
 *
 * A source that does not implement it can still be reached by a pasted admin URL, through its own
 * `resolve()`, as long as the value `resolve()` takes is the entity id the URL carries. A source
 * whose stored value is something else (products resolve by SKU) implements {@see self::findById()}.
 *
 * Rows are the source's ordinary rows, `url` included, built with the backend URL builder so the
 * link carries this session's secret key. The ACL check is the caller's: it reads the source's
 * `getAclResource()` before calling either method.
 */
interface JumpSourceInterface
{
    /**
     * Rows for the entity with this id, as read from one of its admin URLs.
     *
     * @param int $id
     * @return array<int, array<string, mixed>>
     */
    public function findById(int $id): array;

    /**
     * Rows whose public number (an increment id, a SKU) equals the term exactly.
     *
     * @param string $term
     * @return array<int, array<string, mixed>>
     */
    public function findByNumber(string $term): array;
}
