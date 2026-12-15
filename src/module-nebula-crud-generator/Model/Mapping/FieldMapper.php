<?php

declare(strict_types=1);

namespace Nebula\CrudGenerator\Model\Mapping;

use Nebula\CrudGenerator\Model\Schema\ColumnDefinition;
use Nebula\CrudGenerator\Model\Schema\TableDefinition;

class FieldMapper
{
    public const KNOWN_FK_SOURCES = [
        'store_id' => 'nebula.store.view',
        'website_id' => 'magento.theme.scope.website',
        'customer_group_id' => 'magento.customer.group',
    ];
    public const SEARCHABLE_NAMES = ['name', 'title', 'sku', 'code', 'email', 'label', 'identifier'];
    public const WYSIWYG_NAMES = ['content', 'description', 'body'];
    private const TIMESTAMP_NAMES = [
        'created_at',
        'updated_at',
        'creation_time',
        'update_time',
        'modification_time',
    ];

    public function __construct(private readonly PhpTypeMapper $phpTypeMapper)
    {
    }

    /**
     * @return array<string, MappedColumn>
     */
    public function map(TableDefinition $table, GeneratorOptions $options): array
    {
        $result = [];
        foreach ($table->columns as $name => $column) {
            $result[$name] = $this->mapColumn($column, $table, $options);
        }
        return $result;
    }

    private function mapColumn(ColumnDefinition $col, TableDefinition $table, GeneratorOptions $options): MappedColumn
    {
        $phpType = $this->phpTypeMapper->phpType($col);
        $name = $col->name;
        $isPk = $name === $table->primaryKey;
        // Robust auto-timestamp detection: Magento's own convention names
        // (created_at/updated_at/creation_time/update_time/modification_time),
        // any column declared with onUpdate=true (the DB stamps it on every
        // UPDATE regardless of what it's called, e.g. Magento core's own
        // "update_time" columns), as well as any column whose default carries
        // CURRENT_TIMESTAMP (regardless of name) are managed by the
        // DB/framework, not the merchant, so they must never become editable
        // form fields.
        $isAutoTimestamp = in_array($name, self::TIMESTAMP_NAMES, true)
            || $col->onUpdate
            || ($col->default !== null && stripos($col->default, 'CURRENT_TIMESTAMP') !== false);

        // Base defaults.
        $formField = null;
        $optionSource = null;
        $gridType = null;
        $gridFilter = null;
        $gridSortable = false;
        $gridSearchable = false;
        $formDisableOnEdit = false;

        if ($isPk) {
            // An auto-increment identity PK is assigned by the DB, so it stays a
            // hidden field. A merchant-supplied (non-identity) PK — a string code,
            // a UUID, or a manually-assigned int — must be editable and required so
            // a record can be created at all, and is locked on edit (disableOnEdit)
            // because a primary key is immutable once assigned.
            if ($col->identity) {
                $formField = 'hidden';
            } else {
                $formField = 'text';
                $formDisableOnEdit = true;
            }
            $gridType = 'text';
            $gridFilter = 'range';
            $gridSortable = true;
        } elseif ($isAutoTimestamp) {
            $formField = null; // excluded from the form
            $gridType = 'date';
            $gridFilter = 'date';
            $gridSortable = true;
        } elseif ($this->isForeignKey($col, $table)) {
            $formField = 'select';
            $optionSource = self::KNOWN_FK_SOURCES[$name] ?? null;
            $gridType = 'text';
            $gridFilter = 'select';
            $gridSortable = true;
        } elseif ($col->isBoolean() || str_starts_with($name, 'is_') || $name === 'enabled') {
            $formField = 'toggle';
            $gridType = 'boolean';
            $gridFilter = 'select';
            $gridSortable = true;
        } elseif (in_array($col->xsiType, ['int', 'smallint', 'bigint', 'tinyint'], true)) {
            $formField = 'text';
            $gridType = 'text';
            $gridFilter = 'range';
            $gridSortable = true;
        } elseif (in_array($col->xsiType, ['decimal', 'float', 'double'], true)) {
            $formField = 'text';
            $gridType = 'text';
            $gridFilter = 'range';
            $gridSortable = true;
        } elseif ($col->xsiType === 'date') {
            $formField = 'date';
            $gridType = 'date';
            $gridFilter = 'date';
            $gridSortable = true;
        } elseif (in_array($col->xsiType, ['datetime', 'timestamp'], true)) {
            $formField = 'datetime';
            $gridType = 'date';
            $gridFilter = 'date';
            $gridSortable = true;
        } elseif (in_array($col->xsiType, ['text', 'mediumtext', 'longtext'], true)) {
            $formField = 'textarea';
            // long text stays out of the grid; the "wysiwyg" flag override (below) can
            // promote this to a WYSIWYG editor. self::WYSIWYG_NAMES is not consulted here
            // by design: base heuristics never guess wysiwyg, only the explicit flag does.
        } elseif (in_array($col->xsiType, ['json', 'blob', 'mediumblob', 'longblob', 'varbinary'], true)) {
            $formField = null;
        } else { // varchar and anything string like
            $formField = 'text';
            $gridType = 'text';
            $gridFilter = 'text';
            $gridSortable = true;
            $gridSearchable = in_array($name, self::SEARCHABLE_NAMES, true);
        }

        // Flag overrides (see precedence note in the plan). --exclude is sticky:
        // the README documents it as "omit[s] entirely", so an excluded column
        // must not be resurrected by a later --select/--wysiwyg/--hidden
        // override. Returning here, before any other override is applied,
        // guarantees that.
        if (in_array($name, $options->exclude, true)) {
            return new MappedColumn(
                $col,
                $phpType,
                $col->nullable,
                null,
                false,
                null,
                null,
                null,
                false,
                false,
            );
        }
        if ($options->gridCols !== null && !in_array($name, $options->gridCols, true)) {
            $gridType = null;
            $gridFilter = null;
        }
        if ($options->searchable !== null) {
            $gridSearchable = in_array($name, $options->searchable, true);
        }
        if (array_key_exists($name, $options->select)) {
            $formField = 'select';
            $optionSource = $options->select[$name];
        }
        if (in_array($name, $options->wysiwyg, true)) {
            $formField = 'wysiwyg';
        }
        if (in_array($name, $options->hidden, true)) {
            $formField = 'hidden';
            $gridType = null;
            $gridFilter = null;
        }
        $formReadonly = in_array($name, $options->readonly, true);

        return new MappedColumn(
            $col,
            $phpType,
            $col->nullable,
            $formField,
            $formReadonly,
            $optionSource,
            $gridType,
            $gridFilter,
            $gridSortable,
            $gridSearchable,
            $formDisableOnEdit,
        );
    }

    private function isForeignKey(ColumnDefinition $col, TableDefinition $table): bool
    {
        return $table->foreignKeyFor($col->name) !== null
            || array_key_exists($col->name, self::KNOWN_FK_SOURCES);
    }
}
