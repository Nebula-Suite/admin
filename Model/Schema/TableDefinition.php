<?php

declare(strict_types=1);

namespace Nebula\CrudGenerator\Model\Schema;

class TableDefinition
{
    /**
     * @param array<string, ColumnDefinition> $columns
     * @param array<int, array{column: string, referenceTable: string, referenceColumn: string}> $foreignKeys
     */
    public function __construct(
        public readonly string $name,
        public readonly array $columns,
        public readonly ?string $primaryKey,
        public readonly array $foreignKeys = [],
    ) {
    }

    public function getColumn(string $name): ?ColumnDefinition
    {
        return $this->columns[$name] ?? null;
    }

    /**
     * @return array{column: string, referenceTable: string, referenceColumn: string}|null
     */
    public function foreignKeyFor(string $column): ?array
    {
        foreach ($this->foreignKeys as $fk) {
            if ($fk['column'] === $column) {
                return $fk;
            }
        }
        return null;
    }
}
