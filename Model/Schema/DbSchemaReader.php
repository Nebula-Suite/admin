<?php

declare(strict_types=1);

namespace Nebula\CrudGenerator\Model\Schema;

class DbSchemaReader
{
    private const XSI_NS = 'http://www.w3.org/2001/XMLSchema-instance';

    public function readFromFile(string $path, string $table): TableDefinition
    {
        if (!is_readable($path)) {
            throw new \InvalidArgumentException(sprintf('db_schema file "%s" is not readable.', $path));
        }

        $dom = new \DOMDocument();
        if (!$dom->load($path)) {
            throw new \InvalidArgumentException(sprintf('db_schema file "%s" is not valid XML.', $path));
        }

        $tableNode = $this->findTableNode($dom, $table);
        if ($tableNode === null) {
            throw new \InvalidArgumentException(sprintf('Table "%s" not found in %s.', $table, $path));
        }

        return new TableDefinition(
            $table,
            $this->readColumns($tableNode),
            $this->readPrimaryKey($tableNode, $table),
            $this->readForeignKeys($tableNode),
        );
    }

    /**
     * Resolves a table across ALL scanned db_schema.xml files and returns the
     * MERGED declaration, plus which module owns the base declaration so callers
     * can emit a correct module dependency for the generated module.
     *
     * Magento's declarative schema is the union of every module's db_schema.xml:
     * a table declared by one module can be extended by a later module in load
     * order (adding columns, adding foreign keys, or soft-deleting a column with
     * disabled="true"). Reading only the first declaration would miss all such
     * cross-module extensions, so this folds every declaring module together in
     * the given map order (= module load order):
     *
     *   - Columns: a column a later module adds is appended; a later module's
     *     disabled="true" removes a column an earlier module declared; a
     *     redeclared column keeps its original position but takes the later
     *     module's attributes (Magento's last-wins within load order).
     *   - Foreign keys: union across all declaring modules, deduped by FK column
     *     (later declaration on the same column wins).
     *   - Primary key: taken from wherever it is declared (a table has exactly
     *     one PK, set in the base declaration).
     *   - ownerModule: the FIRST module that declares the table (base
     *     declaration), which drives the generated module's dependency.
     *
     * @param array<string, string> $modulePaths Map of module name => db_schema.xml path.
     */
    public function readFromModules(string $table, array $modulePaths): TableResolution
    {
        /** @var array<string, ColumnDefinition> $columns Ordered map name => definition. */
        $columns = [];
        /** @var array<int, array{column: string, referenceTable: string, referenceColumn: string}> $foreignKeys */
        $foreignKeys = [];
        $primaryKey = null;
        $ownerModule = null;
        $found = false;

        foreach ($modulePaths as $moduleName => $path) {
            if (!is_readable($path)) {
                continue;
            }
            $dom = new \DOMDocument();
            if (!@$dom->load($path)) {
                continue;
            }
            $tableNode = $this->findTableNode($dom, $table);
            if ($tableNode === null) {
                continue;
            }

            if (!$found) {
                $found = true;
                // Owner = the module whose db_schema.xml declares the base table.
                $ownerModule = (string) $moduleName;
            }

            $unit = $this->parseTableUnit($tableNode, $table);

            // Soft-delete first: a disabled="true" here removes a column an
            // earlier module declared (a column can only be enabled OR disabled
            // within a single file, so this file's own additions are unaffected).
            foreach ($unit['disabled'] as $disabledName) {
                unset($columns[$disabledName]);
            }
            // Then add/override: assigning an existing key keeps its position and
            // takes the later attributes; a new key is appended.
            foreach ($unit['columns'] as $name => $definition) {
                $columns[$name] = $definition;
            }
            foreach ($unit['foreignKeys'] as $foreignKey) {
                $foreignKeys = $this->mergeForeignKey($foreignKeys, $foreignKey);
            }
            if ($unit['primaryKey'] !== null) {
                $primaryKey = $unit['primaryKey'];
            }
        }

        if (!$found) {
            throw new \InvalidArgumentException(sprintf(
                'Table "%s" was not found in any scanned db_schema.xml. Pass --schema to point at the right file.',
                $table
            ));
        }

        return new TableResolution(
            new TableDefinition($table, $columns, $primaryKey, $foreignKeys),
            $ownerModule
        );
    }

    /**
     * Parses a single <table> node into an intermediate merge unit that
     * readFromModules() folds together across modules. Enabled columns and
     * soft-deleted (disabled="true") column names are kept separate so the fold
     * can apply removals against columns declared by earlier modules.
     *
     * @return array{
     *     columns: array<string, ColumnDefinition>,
     *     disabled: array<int, string>,
     *     primaryKey: string|null,
     *     foreignKeys: array<int, array{column: string, referenceTable: string, referenceColumn: string}>
     * }
     */
    private function parseTableUnit(\DOMElement $tableNode, string $table): array
    {
        $columns = [];
        $disabled = [];
        foreach ($tableNode->childNodes as $node) {
            if (!$node instanceof \DOMElement || $node->tagName !== 'column') {
                continue;
            }
            if ($node->getAttribute('disabled') === 'true') {
                $disabled[] = $node->getAttribute('name');
                continue;
            }
            $columns[$node->getAttribute('name')] = $this->buildColumn($node);
        }

        return [
            'columns' => $columns,
            'disabled' => $disabled,
            'primaryKey' => $this->readPrimaryKey($tableNode, $table),
            'foreignKeys' => $this->readForeignKeys($tableNode),
        ];
    }

    /**
     * Unions a foreign key into the accumulated set, deduped by FK column: a
     * later module redeclaring the constraint on the same column replaces the
     * earlier one (last-wins within load order) rather than duplicating it,
     * matching how TableDefinition::foreignKeyFor() resolves a column.
     *
     * @param array<int, array{column: string, referenceTable: string, referenceColumn: string}> $foreignKeys
     * @param array{column: string, referenceTable: string, referenceColumn: string} $foreignKey
     * @return array<int, array{column: string, referenceTable: string, referenceColumn: string}>
     */
    private function mergeForeignKey(array $foreignKeys, array $foreignKey): array
    {
        foreach ($foreignKeys as $index => $existing) {
            if ($existing['column'] === $foreignKey['column']) {
                $foreignKeys[$index] = $foreignKey;
                return $foreignKeys;
            }
        }
        $foreignKeys[] = $foreignKey;
        return $foreignKeys;
    }

    private function findTableNode(\DOMDocument $dom, string $table): ?\DOMElement
    {
        foreach ($dom->getElementsByTagName('table') as $node) {
            if ($node instanceof \DOMElement && $node->getAttribute('name') === $table) {
                return $node;
            }
        }
        return null;
    }

    /**
     * @return array<string, ColumnDefinition>
     */
    private function readColumns(\DOMElement $tableNode): array
    {
        $columns = [];
        foreach ($tableNode->childNodes as $node) {
            if (!$node instanceof \DOMElement || $node->tagName !== 'column') {
                continue;
            }
            // Magento's declarative-schema soft-delete: a column can be removed by a
            // later module simply declaring the same column with disabled="true". The
            // column no longer exists in the DB after setup:upgrade runs, so generating
            // code against it would reference a non-existent field. Skip it entirely.
            // (Cross-module removal is handled by readFromModules(); within a single
            // file a disabled column is simply omitted.)
            if ($node->getAttribute('disabled') === 'true') {
                continue;
            }
            $columns[$node->getAttribute('name')] = $this->buildColumn($node);
        }
        return $columns;
    }

    /**
     * Builds a ColumnDefinition from a single <column> node. Shared by the
     * single-file (readColumns) and merged multi-module (parseTableUnit) paths
     * so both produce identically-shaped columns.
     */
    private function buildColumn(\DOMElement $node): ColumnDefinition
    {
        $lengthAttr = $node->getAttribute('length');
        // The real XSD attribute is snake_case "on_update" (see
        // Setup/Declaration/Schema/etc/types/datetime/default.xsd); also accept a
        // camelCase "onUpdate" defensively so a hand-authored/non-standard schema
        // still gets auto-timestamp detection right.
        $onUpdate = $node->getAttribute('on_update') === 'true'
            || $node->getAttribute('onUpdate') === 'true';

        return new ColumnDefinition(
            $node->getAttribute('name'),
            $node->getAttributeNS(self::XSI_NS, 'type'),
            $node->getAttribute('nullable') === 'true',
            $node->getAttribute('identity') === 'true',
            $lengthAttr === '' ? null : (int) $lengthAttr,
            $node->hasAttribute('default') ? $node->getAttribute('default') : null,
            $node->hasAttribute('comment') ? $node->getAttribute('comment') : null,
            $onUpdate,
        );
    }

    private function readPrimaryKey(\DOMElement $tableNode, string $table): ?string
    {
        foreach ($tableNode->getElementsByTagName('constraint') as $node) {
            if (!$node instanceof \DOMElement) {
                continue;
            }
            if ($node->getAttributeNS(self::XSI_NS, 'type') !== 'primary') {
                continue;
            }
            $pkColumns = [];
            foreach ($node->getElementsByTagName('column') as $col) {
                if ($col instanceof \DOMElement) {
                    $pkColumns[] = $col->getAttribute('name');
                }
            }
            if (count($pkColumns) > 1) {
                throw new \InvalidArgumentException(sprintf(
                    'Table "%s" has a composite primary key (%s). The generator supports single column primary keys only.',
                    $table,
                    implode(', ', $pkColumns)
                ));
            }
            return $pkColumns[0] ?? null;
        }
        return null;
    }

    /**
     * @return array<int, array{column: string, referenceTable: string, referenceColumn: string}>
     */
    private function readForeignKeys(\DOMElement $tableNode): array
    {
        $fks = [];
        foreach ($tableNode->getElementsByTagName('constraint') as $node) {
            if (!$node instanceof \DOMElement) {
                continue;
            }
            if ($node->getAttributeNS(self::XSI_NS, 'type') !== 'foreign') {
                continue;
            }
            $fks[] = [
                'column' => $node->getAttribute('column'),
                'referenceTable' => $node->getAttribute('referenceTable'),
                'referenceColumn' => $node->getAttribute('referenceColumn'),
            ];
        }
        return $fks;
    }
}
