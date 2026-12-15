<?php

declare(strict_types=1);

namespace Nebula\CrudGenerator\Model\Mapping;

use Nebula\CrudGenerator\Model\Schema\ColumnDefinition;

class PhpTypeMapper
{
    public function phpType(ColumnDefinition $col): string
    {
        if ($col->isBoolean()) {
            return 'bool';
        }
        return match ($col->xsiType) {
            'int', 'smallint', 'bigint', 'tinyint' => 'int',
            // decimal -> string preserves exact precision (the Magento Web-API
            // convention for money/measurement columns); float/double are
            // inherently approximate, so they stay float.
            'decimal' => 'string',
            'float', 'double' => 'float',
            default => 'string',
        };
    }
}
