<?php

declare(strict_types=1);

namespace Nebula\CrudGenerator\Model\Validation;

use Magento\Framework\Component\ComponentRegistrar;

/**
 * Production wiring for {@see JsonSchemaValidator}.
 *
 * JsonSchemaValidator itself keeps a plain two-string constructor (gridSchemaPath,
 * formSchemaPath) so unit tests can construct it directly against fixture/explicit
 * paths. Magento's DI container cannot autowire bare `string` constructor arguments
 * from a computed value, so this subclass resolves the real Nebula_Component
 * module directory at runtime (via the fully autowirable ComponentRegistrar) and
 * hands the two real schema paths up to the parent constructor. di.xml points the
 * base class at this subclass via a <preference>, so any autowired resolution of
 * JsonSchemaValidator (including inside ValidationPipeline) receives real paths in
 * production without changing JsonSchemaValidator's own constructor signature.
 */
class ModuleJsonSchemaValidator extends JsonSchemaValidator
{
    private const SCHEMA_MODULE = 'Nebula_Component';

    public function __construct(ComponentRegistrar $componentRegistrar)
    {
        $moduleDir = $componentRegistrar->getPath(ComponentRegistrar::MODULE, self::SCHEMA_MODULE);
        if ($moduleDir === null) {
            throw new \RuntimeException(sprintf(
                '"%s" module is not registered; cannot resolve its grid/form JSON schemas.',
                self::SCHEMA_MODULE
            ));
        }

        parent::__construct(
            rtrim($moduleDir, '/') . '/schemas/grid.schema.json',
            rtrim($moduleDir, '/') . '/schemas/form.schema.json',
        );
    }
}
