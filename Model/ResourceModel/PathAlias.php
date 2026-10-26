<?php

declare(strict_types=1);

namespace Nebula\Media\Model\ResourceModel;

use Magento\Framework\App\ResourceConnection;

/**
 * Where a file used to live, so a stale reference can still be resolved after it moves.
 *
 * The usage seam tells a merchant what points at a file BEFORE it moves, and Move refuses when it
 * cannot vouch for the answer. This table is the other half: the references nobody knew about.
 * Core's tracking covers CMS pages, blocks, categories and product descriptions, and there is
 * always something it does not — a theme's JSON, a widget parameter, a hand-written template, an
 * export somebody mailed out last year.
 *
 * So a move records where the file went, and a 404 on an old path can be answered rather than
 * guessed at. That is deliberately NOT a redirect built in here: what to do with the knowledge is
 * a question for the surface that hits the 404, and free's job is to still know the answer.
 *
 * CHAINS RESOLVE, and that is the only subtle thing in the class. Move a file twice and there are
 * two rows: A -> B and B -> C. A reference to A must resolve to C, not to B, or the second move
 * silently breaks everything the first one fixed.
 */
class PathAlias
{
    public const TABLE = 'nebula_media_alias';

    /** A chain longer than this is a loop or a pathological history; either way, stop walking. */
    private const MAX_HOPS = 16;

    public function __construct(
        private readonly ResourceConnection $resource
    ) {
    }

    /**
     * Record that `$oldPath` is now `$newPath`.
     *
     * Overwrites any existing row for the old path: a file that moves back and forth should leave
     * one row saying where it is now, not a history nobody reads.
     */
    public function record(string $oldPath, string $newPath): void
    {
        if ($oldPath === '' || $newPath === '' || $oldPath === $newPath) {
            return;
        }

        $connection = $this->resource->getConnection();

        $connection->insertOnDuplicate(
            $this->resource->getTableName(self::TABLE),
            [
                'old_path_hash' => hash('sha256', $oldPath),
                'old_path' => $oldPath,
                'new_path' => $newPath,
                'created_at' => time(),
            ],
            ['old_path', 'new_path', 'created_at']
        );

        // The destination is now occupied, so any alias that pointed AT it as an old path is
        // describing a file that no longer lives there. Dropping it stops a resolve walking into
        // a stale hop. Cheap, and it keeps the chain honest.
        $connection->delete(
            $this->resource->getTableName(self::TABLE),
            ['old_path_hash = ?' => hash('sha256', $newPath)]
        );
    }

    /**
     * Where a path ended up, following the chain, or null if it was never moved.
     */
    public function resolve(string $path): ?string
    {
        $connection = $this->resource->getConnection();
        $table = $this->resource->getTableName(self::TABLE);

        $current = $path;
        $seen = [$path => true];

        for ($hop = 0; $hop < self::MAX_HOPS; $hop++) {
            // CAST FIRST, then compare. `fetchOne()` is DECLARED as returning a string and
            // actually returns `false` when there is no row, so a strict `=== ''` never fires and
            // the walk continues with `(string) false`, which is `''`. That resolved every
            // unmoved path to the empty string instead of null — a chain into nowhere, reported
            // as if it were an answer. Casting collapses both spellings of "no row" into one.
            $next = (string) $connection->fetchOne(
                $connection->select()
                    ->from($table, ['new_path'])
                    ->where('old_path_hash = ?', hash('sha256', $current))
                    ->limit(1)
            );

            if ($next === '') {
                return $current === $path ? null : $current;
            }

            // A cycle. Returning what we have beats looping, and beats returning null, which would
            // read as "never moved" about a file that certainly did.
            if (isset($seen[$next])) {
                return $current === $path ? null : $current;
            }

            $seen[$next] = true;
            $current = $next;
        }

        return $current;
    }

    /**
     * Forget a path's alias, for when the file is deleted rather than moved.
     */
    public function forget(string $path): void
    {
        $this->resource->getConnection()->delete(
            $this->resource->getTableName(self::TABLE),
            ['old_path_hash = ?' => hash('sha256', $path)]
        );
    }
}
