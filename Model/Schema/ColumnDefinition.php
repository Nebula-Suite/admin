<?php

declare(strict_types=1);

namespace Nebula\CrudGenerator\Model\Schema;

class ColumnDefinition
{
    public function __construct(
        public readonly string $name,
        public readonly string $xsiType,
        public readonly bool $nullable,
        public readonly bool $identity,
        public readonly ?int $length = null,
        public readonly ?string $default = null,
        public readonly ?string $comment = null,
        /**
         * Magento's declarative-schema `on_update="true"` attribute (datetime/timestamp
         * columns only): the DB engine stamps this column on every UPDATE, so it is
         * managed automatically and must never become an editable form field, regardless
         * of the column's name. See FieldMapper's auto-timestamp detection.
         */
        public readonly bool $onUpdate = false,
    ) {
    }

    public function isBoolean(): bool
    {
        if ($this->xsiType === 'boolean') {
            return true;
        }
        return $this->xsiType === 'tinyint' && $this->length === 1;
    }
}
