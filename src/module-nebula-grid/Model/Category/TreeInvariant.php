<?php

declare(strict_types=1);

namespace Nebula\Grid\Model\Category;

/**
 * The one place that knows what a consistent category tree looks like.
 *
 * A category's position is written three times in `catalog_category_entity`:
 *
 *   parent_id  the edge in the tree graph
 *   path       the materialised chain of ancestor ids, ending at the row itself
 *   level      the depth of that chain
 *
 * Three columns for one fact, so they can disagree — and when they did, every piece of code that
 * cared picked a direction on its own. The path repair assumed `parent_id` was the truth. The save
 * observer assumed the same and silently rewrote `path`. The parent repair assumed the opposite. Each
 * was right about the corruption it was written for and would have made the other one worse. That
 * spread of private opinions is the actual defect this class exists to end: **nothing else decides
 * which column is right.**
 *
 * The rule is a vote, not a preference. Each pair of columns either corroborates or contradicts:
 *
 *   path ↔ level       level equals the path's depth
 *   path ↔ parent_id   parent_id is the path's second-to-last segment
 *   parent_id ↔ level  level equals the depth of the chain walked through parent_id
 *
 * Two witnesses against one identify the column that drifted, and which one it is decides the
 * direction of the repair rather than an assumption in the caller:
 *
 *   - OPEN-WAVES D26 wrote a wrong `parent_id` while the save-time observer preserved `path`, so
 *     path agrees with level and parent_id stands alone → PARENT_DRIFT, restore parent from path.
 *   - A malformed `path` from a buggy save leaves parent_id and level agreeing → PATH_DRIFT,
 *     rebuild path from the parent chain.
 *
 * When there is no majority the row is UNRESOLVABLE and stays untouched. Two columns disagreeing
 * with no third to break the tie is not something to guess at: the descendants' own paths would
 * settle it, and a human reading them takes a minute, where a wrong automatic repair moves a branch
 * of the catalogue and cascades. A repair that guesses is how you get a second outage.
 */
class TreeInvariant
{
    public const CONSISTENT = 'consistent';
    public const PATH_DRIFT = 'path_drift';
    public const PARENT_DRIFT = 'parent_drift';
    public const UNRESOLVABLE = 'unresolvable';

    /** Depth ceiling when walking parents, so a cycle terminates instead of hanging. */
    private const MAX_DEPTH = 100;

    /**
     * Classify every row.
     *
     * @param array<int, array{parent_id:int, path:string, level:int}> $rows keyed by entity id
     * @return array<int, array{
     *     entity_id:int, kind:string, parent_id:int, path:string, level:int,
     *     correct_parent:int|null, correct_path:string|null, correct_level:int|null,
     *     deferred:bool
     * }> the rows that are not consistent, keyed by entity id
     */
    public function inspect(array $rows): array
    {
        $findings = [];

        foreach ($rows as $entityId => $row) {
            $finding = $this->classify((int) $entityId, $row, $rows);
            if ($finding['kind'] !== self::CONSISTENT) {
                $findings[(int) $entityId] = $finding;
            }
        }

        // A row sitting under a broken ancestor is judged on evidence that is itself broken, so its
        // verdict is not to be acted on yet — the live run that caught this "repaired" a healthy
        // category by rewriting its path from a corrupted parent above it. Mark those and let the
        // caller fix the ancestors first and look again; {@see TreeIntegrity::plan()} iterates until
        // the tree stops changing.
        foreach ($findings as $entityId => $finding) {
            $findings[$entityId]['deferred'] = $this->hasUnresolvedAncestor($entityId, $rows, $findings);
        }

        return $findings;
    }

    /**
     * @param array<int, array{parent_id:int, path:string, level:int}> $rows
     * @param array<int, array<string, mixed>> $findings
     */
    private function hasUnresolvedAncestor(int $entityId, array $rows, array $findings): bool
    {
        $ancestors = [];

        // Everything the row names as an ancestor, from either witness — a repair driven by one of
        // them is unsafe while either is in doubt.
        foreach (explode('/', (string) ($rows[$entityId]['path'] ?? '')) as $segment) {
            if (ctype_digit($segment) && (int) $segment !== $entityId) {
                $ancestors[(int) $segment] = true;
            }
        }

        $current = (int) ($rows[$entityId]['parent_id'] ?? 0);
        for ($guard = 0; $guard < self::MAX_DEPTH && $current !== 0 && isset($rows[$current]); $guard++) {
            if ($current === $entityId) {
                break;
            }
            $ancestors[$current] = true;
            $current = (int) $rows[$current]['parent_id'];
        }

        foreach (array_keys($ancestors) as $ancestorId) {
            if (isset($findings[$ancestorId])) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param array<int, array{parent_id:int, path:string, level:int}> $rows
     * @return array<string, mixed>
     */
    public function classify(int $entityId, array $row, array $rows): array
    {
        $parentId = (int) $row['parent_id'];
        $path = (string) $row['path'];
        $level = (int) $row['level'];

        $fromPath = $this->readPath($entityId, $path, $rows);
        $fromParent = $this->walkParents($entityId, $rows);

        // path ↔ level, path ↔ parent_id, parent_id ↔ level.
        $pathMatchesLevel = $fromPath !== null && $fromPath['level'] === $level;
        $pathMatchesParent = $fromPath !== null && $fromPath['parent_id'] === $parentId;
        $parentMatchesLevel = $fromParent !== null && $fromParent['level'] === $level;

        // Consistency is local: this row's own three columns agree. It deliberately does not require
        // the whole chain above to be walkable, because a broken ancestor is the ancestor's finding,
        // not this row's. Demanding a clean chain here would report every descendant of one drifted
        // category as damaged, and a repair list that names innocent rows is one nobody trusts.
        //
        // Either witness pair is enough, and both are needed as alternatives: a corrupted *ancestor*
        // invalidates this row's path check (its prefix no longer matches) while leaving the parent
        // chain intact, and a corrupted ancestor parent does the reverse. Checking only one of them
        // reported healthy children as damaged and, worse, "repaired" them from the corruption above.
        if ($fromPath !== null && $pathMatchesParent && $pathMatchesLevel) {
            return $this->finding($entityId, self::CONSISTENT, $row);
        }
        if ($fromParent !== null && $fromParent['path'] === $path && $fromParent['level'] === $level) {
            return $this->finding($entityId, self::CONSISTENT, $row);
        }

        // Descendants are the strongest witness there is, and the only one that comes from outside
        // the row: a category's children carry its path as their own prefix, so they cannot be
        // fooled by a `path` and `level` that were corrupted together into a coherent lie. Core's
        // own bad branch writes exactly that pair (`setPath($parent->getPath())` then `setLevel`),
        // so the majority vote alone would read such a row as parent drift and move it. Where
        // descendants exist they decide; a leaf has none, and falls back to the vote.
        $corroborates = $this->descendantVerdict(
            $entityId,
            $fromPath !== null ? $path : '',
            $fromParent['path'] ?? null,
            $rows
        );

        if ($corroborates === 'path' && $fromPath !== null) {
            return $this->finding($entityId, self::PARENT_DRIFT, $row, [
                'correct_parent' => $fromPath['parent_id'],
                'correct_level' => $fromPath['level'] === $level ? null : $fromPath['level'],
            ]);
        }

        if ($corroborates === 'parent' && $fromParent !== null) {
            return $this->finding($entityId, self::PATH_DRIFT, $row, [
                'correct_path' => $fromParent['path'],
                'correct_level' => $fromParent['level'],
            ]);
        }

        // The path carries two witnesses (itself and level) and parent_id stands alone: D26.
        if ($pathMatchesLevel && !$pathMatchesParent) {
            return $this->finding($entityId, self::PARENT_DRIFT, $row, [
                'correct_parent' => $fromPath['parent_id'],
            ]);
        }

        // parent_id and level agree, so the path is the outlier and can be rebuilt from the chain.
        if ($fromParent !== null && $parentMatchesLevel && $fromParent['path'] !== $path) {
            return $this->finding($entityId, self::PATH_DRIFT, $row, [
                'correct_path' => $fromParent['path'],
                'correct_level' => $fromParent['level'],
            ]);
        }

        // A shop category whose parent and path both collapsed to the tree root has
        // lost its position. Rebuilding from that parent would turn it into a real
        // root category. Its deeper level contradicts that move; require external
        // evidence (such as a backup) instead of cementing the corruption.
        if ($fromPath === null && $parentId <= 1 && $level > 1) {
            return $this->finding($entityId, self::UNRESOLVABLE, $row);
        }

        // A sound parent chain and a path that is not sound at all: still a path rebuild, because
        // there is nothing on the path's side to weigh against it.
        if ($fromParent !== null && $fromPath === null) {
            return $this->finding($entityId, self::PATH_DRIFT, $row, [
                'correct_path' => $fromParent['path'],
                'correct_level' => $fromParent['level'],
            ]);
        }

        // A sound path and a parent chain that goes nowhere: restore the parent.
        if ($fromPath !== null && $fromParent === null) {
            return $this->finding($entityId, self::PARENT_DRIFT, $row, [
                'correct_parent' => $fromPath['parent_id'],
                'correct_level' => $fromPath['level'],
            ]);
        }

        return $this->finding($entityId, self::UNRESOLVABLE, $row);
    }

    /**
     * Ask the descendants which position they were filed under.
     *
     * A child's path contains its parent's path as a prefix, so the set of rows sitting under a
     * candidate path is evidence for that candidate that no single row can forge. Only children of
     * *this* row count — a deeper descendant would still match after an intermediate category moved.
     *
     * @param array<int, array{parent_id:int, path:string, level:int}> $rows
     * @return string|null 'path', 'parent', or null when the children are silent or contradict
     */
    private function descendantVerdict(int $entityId, string $storedPath, ?string $chainPath, array $rows): ?string
    {
        $forStored = 0;
        $forChain = 0;

        foreach ($rows as $otherId => $other) {
            if ((int) $otherId === $entityId) {
                continue;
            }
            $otherPath = (string) $other['path'];
            if ($storedPath !== '' && $otherPath === $storedPath . '/' . $otherId) {
                $forStored++;
            }
            if ($chainPath !== null && $chainPath !== '' && $otherPath === $chainPath . '/' . $otherId) {
                $forChain++;
            }
        }

        if ($forStored > 0 && $forChain === 0) {
            return 'path';
        }
        if ($forChain > 0 && $forStored === 0) {
            return 'parent';
        }

        return null;
    }

    /**
     * What a sound `path` says about this row, or null when the path cannot be read as a chain.
     *
     * Sound means: digits only, ends at this row, and every ancestor it names exists and carries the
     * matching prefix as its own path. Without that last check a path is only coincidentally chain
     * shaped, and a repair built on it would move the row somewhere nobody asked for.
     *
     * @param array<int, array{parent_id:int, path:string, level:int}> $rows
     * @return array{parent_id:int, level:int}|null
     */
    private function readPath(int $entityId, string $path, array $rows): ?array
    {
        if ($path === '') {
            return null;
        }

        $segments = explode('/', $path);
        foreach ($segments as $segment) {
            if ($segment === '' || !ctype_digit($segment)) {
                return null;
            }
        }

        if ((int) end($segments) !== $entityId) {
            return null;
        }

        $level = count($segments) - 1;

        // The tree root names only itself.
        if (count($segments) === 1) {
            return ['parent_id' => 0, 'level' => 0];
        }

        // Every ancestor must exist and agree that it sits where this path says it does.
        $prefix = [];
        foreach (array_slice($segments, 0, -1) as $segment) {
            $prefix[] = $segment;
            $ancestorId = (int) $segment;
            if (!isset($rows[$ancestorId]) || (string) $rows[$ancestorId]['path'] !== implode('/', $prefix)) {
                return null;
            }
        }

        array_pop($segments);

        return ['parent_id' => (int) end($segments), 'level' => $level];
    }

    /**
     * What the `parent_id` chain says, or null when it does not reach the root.
     *
     * @param array<int, array{parent_id:int, path:string, level:int}> $rows
     * @return array{path:string, level:int}|null
     */
    private function walkParents(int $entityId, array $rows): ?array
    {
        $segments = [];
        $current = $entityId;
        $seen = [];

        for ($guard = 0; $guard < self::MAX_DEPTH; $guard++) {
            if ($current === 0) {
                break;
            }
            if (!isset($rows[$current]) || isset($seen[$current])) {
                return null;
            }
            $seen[$current] = true;
            array_unshift($segments, $current);
            $current = (int) $rows[$current]['parent_id'];
        }

        if ($current !== 0 || $segments === []) {
            return null;
        }

        return ['path' => implode('/', $segments), 'level' => count($segments) - 1];
    }

    /**
     * @param array{parent_id:int, path:string, level:int} $row
     * @param array<string, mixed> $correct
     * @return array<string, mixed>
     */
    private function finding(int $entityId, string $kind, array $row, array $correct = []): array
    {
        return [
            'entity_id' => $entityId,
            'kind' => $kind,
            'parent_id' => (int) $row['parent_id'],
            'path' => (string) $row['path'],
            'level' => (int) $row['level'],
            'correct_parent' => $correct['correct_parent'] ?? null,
            'correct_path' => $correct['correct_path'] ?? null,
            'correct_level' => $correct['correct_level'] ?? null,
        ];
    }
}
