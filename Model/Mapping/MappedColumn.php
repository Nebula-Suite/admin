<?php

declare(strict_types=1);

namespace Nebula\CrudGenerator\Model\Mapping;

use Nebula\CrudGenerator\Model\Schema\ColumnDefinition;

class MappedColumn
{
    public function __construct(
        public readonly ColumnDefinition $column,
        public readonly string $phpType,
        public readonly bool $setterNullable,
        public readonly ?string $formField,
        public readonly bool $formReadonly,
        public readonly ?string $optionSource,
        public readonly ?string $gridType,
        public readonly ?string $gridFilter,
        public readonly bool $gridSortable,
        public readonly bool $gridSearchable,
        /**
         * Editable on create, locked on edit — emitted as the form field's
         * "disableOnEdit" flag. Used for a merchant-supplied (non-identity)
         * primary key, which must be set on create but is immutable afterwards.
         */
        public readonly bool $formDisableOnEdit = false,
    ) {
    }

    public function inForm(): bool
    {
        return $this->formField !== null;
    }

    public function inGrid(): bool
    {
        return $this->gridType !== null;
    }

    public function studly(): string
    {
        return str_replace(' ', '', ucwords(str_replace('_', ' ', $this->column->name)));
    }

    public function camel(): string
    {
        return lcfirst($this->studly());
    }
}
