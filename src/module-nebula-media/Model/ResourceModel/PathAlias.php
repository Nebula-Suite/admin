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
     * Forget every alias that leads to a deleted file, earlier hops of a chain included.
     *
     * The deleted path's own row stays: it belongs to a file that moved away from it before.
     * Rows leading to a path that also has a trashed file, recorded before it was trashed, stay too.
     *
     * @param string[] $paths
     * @param int|null $recordedUpTo Rows recorded later lead to a newer file at the same path.
     */
    public function forget(array $paths, ?int $recordedUpTo = null): void
    {
        $connection = $this->resource->getConnection();
        $table = $this->resource->getTableName(self::TABLE);
        $targets = array_values($paths);
        $stale = [];

        while ($targets !== []) {
            $select = $connection->select()
                ->from($table, ['entity_id', 'old_path', 'new_path', 'created_at'])
                ->where('new_path IN (?)', $targets);

            if ($recordedUpTo !== null) {
                $select->where('created_at <= ?', $recordedUpTo);
            }

            $rows = $connection->fetchAll($select);
            $trashedAt = $this->lastTrashedAt($targets);
            $deleted = $targets;
            $targets = [];

            foreach ($rows as $row) {
                $newPath = (string) $row['new_path'];

                // The column collation ignores case; the filesystem need not.
                if (isset($stale[$row['entity_id']]) || !in_array($newPath, $deleted, true)) {
                    continue;
                }

                $trashed = $trashedAt[hash('sha256', $newPath)] ?? null;

                if ($trashed !== null && (int) $row['created_at'] <= (int) $trashed) {
                    continue;
                }

                $stale[$row['entity_id']] = true;
                $targets[] = (string) $row['old_path'];
            }
        }

        if ($stale !== []) {
            $connection->delete($table, ['entity_id IN (?)' => array_keys($stale)]);
        }
    }

    /**
     * @param string[] $paths
     * @return array<string, int|string> When each path was last trashed, keyed by its hash.
     */
    private function lastTrashedAt(array $paths): array
    {
        $connection = $this->resource->getConnection();

        return $connection->fetchPairs(
            $connection->select()
                ->from($this->resource->getTableName(Trash::TABLE), ['original_path_hash', 'MAX(deleted_at)'])
                ->where('original_path_hash IN (?)', array_map(
                    static fn (string $path): string => hash('sha256', $path),
                    $paths
                ))
                ->group('original_path_hash')
        );
    }
}
