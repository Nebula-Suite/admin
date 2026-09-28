<?php

declare(strict_types=1);

namespace Nebula\UiBridge\Cache;

use Magento\Framework\Component\ComponentRegistrarInterface;
use Magento\Framework\Module\ModuleListInterface;
use Nebula\UiBridge\Cache\Type\UiBridge;
use Nebula\UiBridge\Engine\TransformResult;

/**
 * @deprecated Prepared definitions include request-specific permissions, URLs, translations and data.
 * They must not enter a shared cache. RuntimeDefinitionResolver memoizes them within a request.
 * This compatibility shim also refuses old file-tier payloads after an upgrade.
 */
class TwoTierCache
{
    public function __construct(
        UiBridge $cache,
        DefinitionStore $store,
        ModuleListInterface $moduleList,
        ComponentRegistrarInterface $componentRegistrar
    ) {
        // Keep the original DI signature for callers upgrading from development builds.
        unset($cache, $store, $moduleList, $componentRegistrar);
    }

    public function load(string $componentName, string $sourceModule, string $sourcePath): ?array
    {
        return null;
    }

    public function save(string $componentName, string $sourceModule, string $sourcePath, string $sourceXml, TransformResult $result): void
    {
        // Deliberately no persistent write; retained for extension API compatibility.
    }
}
