<?php

declare(strict_types=1);

namespace Nebula\Roles\Model\Config;

use Magento\Framework\Config\SchemaLocatorInterface;
use Magento\Framework\Module\Dir;
use Magento\Framework\Module\Dir\Reader as ModuleDirReader;

/**
 * Points the config framework at etc/roles.xsd.
 *
 * The per-file schema is the same as the merged one: roles.xml has no element
 * that only makes sense after merging, so a single file that validates is a
 * merge that validates.
 */
class SchemaLocator implements SchemaLocatorInterface
{
    private string $schema;

    public function __construct(ModuleDirReader $moduleDirReader)
    {
        $this->schema = $moduleDirReader->getModuleDir(Dir::MODULE_ETC_DIR, 'Nebula_Roles')
            . '/roles.xsd';
    }

    public function getSchema(): string
    {
        return $this->schema;
    }

    public function getPerFileSchema(): string
    {
        return $this->schema;
    }
}
