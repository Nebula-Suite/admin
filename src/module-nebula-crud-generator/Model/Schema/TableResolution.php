<?php

declare(strict_types=1);

namespace Nebula\CrudGenerator\Model\Schema;

/**
 * Result of resolving a table's db_schema.xml: the parsed table plus,
 * when it could be determined, the name of the Magento module whose
 * db_schema.xml actually declares the table (e.g. "Magento_Cms" for
 * "cms_block"). The owner is used to emit correct Magento module
 * dependency metadata for generated modules; it is null when the owning
 * module could not be established (e.g. an explicit --schema path that
 * does not live under any registered module directory).
 */
class TableResolution
{
    public function __construct(
        public readonly TableDefinition $table,
        public readonly ?string $ownerModule = null,
    ) {
    }
}
