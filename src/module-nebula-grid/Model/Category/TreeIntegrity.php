<?php

declare(strict_types=1);

namespace Nebula\Grid\Model\Category;

use Magento\Framework\App\ResourceConnection;

/**
 * The database side of {@see TreeInvariant}: read the tree, ask what drifted, write the repair.
 *
 * The classification lives in TreeInvariant, which is pure and tested. This class only moves rows,
 * so there is one implementation of the rule and one place that touches the table — replacing the
 * two half-repairs that used to disagree with each other about which column to trust.
 */
class TreeIntegrity
{
    /** Rounds are bounded so a tree that will not settle stops rather than spins. */
    private const MAX_ROUNDS = 20;

    public function __construct(
        private readonly ResourceConnection $resourceConnection,
        private readonly TreeInvariant $invariant
    ) {
    }

    /**
     * Every row that is not consistent, classified.
     *
     * @return array<int, array<string, mixed>>
     */
    public function inspect(): array
    {
        return $this->invariant->inspect($this->rows());
    }

    /**
     * The verdict on one category, as the tree currently stands.
     *
     * Used by the save-time observer, which cares about a single row and must never act on a verdict
     * reached from broken evidence — so a row deferred behind an unresolved ancestor comes back as
     * null rather than as something to "fix" mid-save.
     *
     * @return array<string, mixed>|null null when consistent, deferred, or absent
     */
    public function findingFor(int $entityId): ?array
    {
        $rows = $this->rows();
        if (!isset($rows[$entityId])) {
            return null;
        }

        $finding = $this->invariant->inspect($rows)[$entityId] ?? null;
        if ($finding === null || $finding['deferred']) {
            return null;
        }

        return $finding;
    }

    /**
     * Work out the whole repair before touching anything.
     *
     * Repairs are planned against an in-memory copy of the tree and re-inspected after each round,
     * because fixing one row changes the evidence for the rows under it. A single pass over one
     * snapshot got this wrong in a way that mattered: with a corrupted ancestor in place, a healthy
     * child was classified as damaged and "repaired" from the corruption above it. Rounds stop when
     * nothing new can be acted on, so a tree that cannot be fully resolved still gets everything
     * that can be.
     *
     * @return array{repairs: array<int, array<string, mixed>>, blocked: array<int, array<string, mixed>>}
     */
    public function plan(): array
    {
        $rows = $this->rows();
        $repairs = [];

        for ($round = 0; $round < self::MAX_ROUNDS; $round++) {
            $findings = $this->invariant->inspect($rows);
            $actionable = array_filter(
                $findings,
                static fn (array $f): bool => !$f['deferred'] && $f['kind'] !== TreeInvariant::UNRESOLVABLE
            );

            if ($actionable === []) {
                return [
                    'repairs' => $repairs,
                    'blocked' => array_values($findings),
                ];
            }

            foreach ($actionable as $entityId => $finding) {
                $repairs[] = $finding;
                if ($finding['correct_parent'] !== null) {
                    $rows[$entityId]['parent_id'] = $finding['correct_parent'];
                }
                if ($finding['correct_path'] !== null) {
                    $rows[$entityId]['path'] = $finding['correct_path'];
                }
                if ($finding['correct_level'] !== null) {
                    $rows[$entityId]['level'] = $finding['correct_level'];
                }
            }
        }

        return [
            'repairs' => $repairs,
            'blocked' => array_values($this->invariant->inspect($rows)),
        ];
    }

    /**
     * Apply {@see plan()} in one transaction.
     *
     * @return array{repairs: array<int, array<string, mixed>>, blocked: array<int, array<string, mixed>>}
     */
    public function repair(bool $dryRun = false): array
    {
        $plan = $this->plan();
        if ($plan['repairs'] === [] || $dryRun) {
            return $plan;
        }

        $connection = $this->resourceConnection->getConnection();
        $table = $this->resourceConnection->getTableName('catalog_category_entity');
        $connection->beginTransaction();
        try {
            foreach ($plan['repairs'] as $finding) {
                $bind = [];
                if ($finding['correct_parent'] !== null) {
                    $bind['parent_id'] = $finding['correct_parent'];
                }
                if ($finding['correct_path'] !== null) {
                    $bind['path'] = $finding['correct_path'];
                }
                if ($finding['correct_level'] !== null) {
                    $bind['level'] = $finding['correct_level'];
                }
                if ($bind === []) {
                    continue;
                }
                $connection->update($table, $bind, ['entity_id = ?' => $finding['entity_id']]);
            }
            $connection->commit();
        } catch (\Throwable $e) {
            $connection->rollBack();
            throw $e;
        }

        return $plan;
    }

    /**
     * @return array<int, array{parent_id:int, path:string, level:int}> keyed by entity id
     */
    private function rows(): array
    {
        $connection = $this->resourceConnection->getConnection();
        $table = $this->resourceConnection->getTableName('catalog_category_entity');

        $rows = [];
        foreach ($connection->fetchAll("SELECT entity_id, parent_id, path, level FROM {$table}") as $row) {
            $rows[(int) $row['entity_id']] = [
                'parent_id' => (int) $row['parent_id'],
                'path' => (string) $row['path'],
                'level' => (int) $row['level'],
            ];
        }

        return $rows;
    }
}
