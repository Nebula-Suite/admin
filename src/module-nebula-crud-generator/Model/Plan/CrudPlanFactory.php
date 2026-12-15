<?php

declare(strict_types=1);

namespace Nebula\CrudGenerator\Model\Plan;

use Nebula\CrudGenerator\Model\Mapping\FieldMapper;
use Nebula\CrudGenerator\Model\Mapping\GeneratorOptions;
use Nebula\CrudGenerator\Model\Schema\TableDefinition;

class CrudPlanFactory
{
    private const ACL_IDENTIFIER_PATTERN = '/^[A-Za-z0-9_]+::[A-Za-z0-9_]+$/';

    public function __construct(private readonly FieldMapper $fieldMapper)
    {
    }

    public function create(TableDefinition $table, GeneratorOptions $options): CrudPlan
    {
        if ($table->primaryKey === null) {
            throw new \InvalidArgumentException(sprintf(
                'Table "%s" has no primary key; cannot generate CRUD.',
                $table->name
            ));
        }
        if (!preg_match('/^[A-Z][A-Za-z0-9]+_[A-Z][A-Za-z0-9]+$/', $options->module)) {
            throw new \InvalidArgumentException(sprintf('Module "%s" must be Vendor_Module shaped.', $options->module));
        }

        [$vendor, $moduleName] = explode('_', $options->module, 2);
        $entity = $options->entity ?? $this->deriveEntity($table->name, $vendor, $moduleName);
        if (!preg_match('/^[A-Z][A-Za-z0-9]*$/', $entity)) {
            throw new \InvalidArgumentException(sprintf(
                'Entity "%s" must be PascalCase letters/digits only (no slashes, dots, or underscores).',
                $entity
            ));
        }
        $entityVariable = lcfirst($entity);
        $entityUrlPath = strtolower($entity);
        $route = $options->route ?? strtolower($vendor . '_' . $moduleName);
        if (!preg_match('/^[a-z][a-z0-9_]*$/', $route)) {
            throw new \InvalidArgumentException(sprintf(
                'Route "%s" must be a lowercase Magento frontName (letters, digits, underscores only).',
                $route
            ));
        }
        $columns = $this->fieldMapper->map($table, $options);
        // Type the primary key by its real mapped type instead of assuming an
        // auto-increment int identity. $columns[$pk]->phpType is the PhpTypeMapper
        // result for the PK column (int for int/bigint/…, string for a varchar/char
        // code or UUID, etc.), and identity comes straight off the PK ColumnDefinition.
        // A single-column PK is guaranteed present here (null/composite PKs are
        // rejected in DbSchemaReader and below), so the fallbacks are defensive only.
        $pkColumn = $table->getColumn($table->primaryKey);
        $primaryKeyPhpType = isset($columns[$table->primaryKey])
            ? $columns[$table->primaryKey]->phpType
            : 'int';
        $primaryKeyIsIdentity = $pkColumn !== null && $pkColumn->identity;
        [$sortField, $sortDir] = $this->defaultSort($table);
        $label = $this->humanize($entity);

        $aclResource = $options->acl ?? $options->module . '::' . $entityUrlPath;
        if (!preg_match(self::ACL_IDENTIFIER_PATTERN, $aclResource)) {
            throw new \InvalidArgumentException(sprintf(
                'ACL resource "%s" must be shaped like "Vendor_Module::identifier".',
                $aclResource
            ));
        }
        $menuParent = $options->menuParent ?? 'Magento_Backend::content';
        if (!preg_match(self::ACL_IDENTIFIER_PATTERN, $menuParent)) {
            throw new \InvalidArgumentException(sprintf(
                'Menu parent "%s" must be shaped like "Vendor_Module::identifier".',
                $menuParent
            ));
        }

        return new CrudPlan(
            $options->module,
            $vendor,
            $moduleName,
            $vendor . '\\' . $moduleName,
            $entity,
            $label,
            $entityVariable,
            $entityUrlPath,
            $table->name,
            $table->primaryKey,
            $primaryKeyPhpType,
            $primaryKeyIsIdentity,
            $columns,
            $route,
            $aclResource,
            $menuParent,
            $options->menuTitle ?? $this->pluralizeLabel($label),
            $options->sortOrder ?? 10,
            $table->name . '_listing',
            $table->name . '_edit',
            $sortField,
            $sortDir,
            $options->ownerModule,
            $options->ownerComposerName,
        );
    }

    private function deriveEntity(string $table, string $vendor, string $moduleName): string
    {
        $parts = explode('_', $table);
        $skip = [strtolower($vendor), strtolower($moduleName)];
        while (count($parts) > 1 && in_array($parts[0], $skip, true)) {
            array_shift($parts);
        }
        $studly = implode('', array_map('ucfirst', $parts));
        return $this->singularize($studly);
    }

    private function singularize(string $word): string
    {
        if (str_ends_with($word, 'ies') && strlen($word) > 3) {
            return substr($word, 0, -3) . 'y';
        }
        foreach (['ses', 'xes', 'zes', 'ches', 'shes'] as $suffix) {
            if (str_ends_with($word, $suffix)) {
                return substr($word, 0, -2);
            }
        }
        if (str_ends_with($word, 'ss') || str_ends_with($word, 'us') || str_ends_with($word, 'is')) {
            return $word;
        }
        if (str_ends_with($word, 's')) {
            return substr($word, 0, -1);
        }
        return $word;
    }

    private function pluralize(string $word): string
    {
        if (str_ends_with($word, 'y')) {
            return substr($word, 0, -1) . 'ies';
        }
        if (str_ends_with($word, 's')) {
            return $word . 'es';
        }
        return $word . 's';
    }

    /**
     * Splits a PascalCase entity name into a human-readable label, e.g.
     * "CmsBlock" -> "Cms Block", "Post" -> "Post".
     */
    private function humanize(string $word): string
    {
        return (string) preg_replace('/(?<!^)(?=[A-Z])/', ' ', $word);
    }

    /**
     * Pluralizes a humanized label by pluralizing its last word, e.g.
     * "Cms Block" -> "Cms Blocks".
     */
    private function pluralizeLabel(string $label): string
    {
        $words = explode(' ', $label);
        $last = array_pop($words);
        $words[] = $this->pluralize($last);
        return implode(' ', $words);
    }

    /**
     * @return array{0: string, 1: string}
     */
    private function defaultSort(TableDefinition $table): array
    {
        if ($table->getColumn('created_at') !== null) {
            return ['created_at', 'desc'];
        }
        return [$table->primaryKey, 'asc'];
    }
}
