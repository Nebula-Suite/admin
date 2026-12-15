<?php

declare(strict_types=1);

namespace Nebula\CrudGenerator\Model\Plan;

use Nebula\CrudGenerator\Model\Mapping\MappedColumn;

class CrudPlan
{
    /**
     * @param array<string, MappedColumn> $columns
     * @param string|null $ownerModule Name of the module whose db_schema.xml declares
     *     $table (e.g. "Magento_Cms"), when it could be determined. Used to add a
     *     <sequence> entry in the generated module.xml.
     * @param string|null $ownerComposerName Composer package name of $ownerModule
     *     (e.g. "magento/module-cms"), when it could be resolved from that module's
     *     own composer.json. Used to add a composer.json require entry.
     */
    public function __construct(
        public readonly string $module,
        public readonly string $vendor,
        public readonly string $moduleName,
        public readonly string $namespace,
        public readonly string $entity,
        public readonly string $label,
        public readonly string $entityVariable,
        public readonly string $entityUrlPath,
        public readonly string $table,
        public readonly string $primaryKey,
        /** PHP type of the primary key ("int" for an identity, "string" for a code/UUID, etc.). */
        public readonly string $primaryKeyPhpType,
        /** Whether the primary key is an auto-increment identity assigned by the DB. */
        public readonly bool $primaryKeyIsIdentity,
        public readonly array $columns,
        public readonly string $route,
        public readonly string $aclResource,
        public readonly string $menuParent,
        public readonly string $menuTitle,
        public readonly int $sortOrder,
        public readonly string $gridId,
        public readonly string $formId,
        public readonly string $defaultSortField,
        public readonly string $defaultSortDirection,
        public readonly ?string $ownerModule = null,
        public readonly ?string $ownerComposerName = null,
    ) {
    }

    public function modelClass(): string
    {
        return $this->namespace . '\\Model\\' . $this->entity;
    }

    public function resourceClass(): string
    {
        return $this->namespace . '\\Model\\ResourceModel\\' . $this->entity;
    }

    public function collectionClass(): string
    {
        return $this->namespace . '\\Model\\ResourceModel\\' . $this->entity . '\\Collection';
    }

    public function collectionAlias(): string
    {
        return $this->table . '.collection';
    }

    public function formProviderAlias(): string
    {
        return $this->table . '.form';
    }

    public function repositoryClass(): string
    {
        return $this->namespace . '\\Model\\' . $this->entity . 'Repository';
    }

    public function repositoryInterface(): string
    {
        return $this->namespace . '\\Api\\' . $this->entity . 'RepositoryInterface';
    }

    public function dataInterface(): string
    {
        return $this->namespace . '\\Api\\Data\\' . $this->entity . 'Interface';
    }

    public function searchResultsInterface(): string
    {
        return $this->namespace . '\\Api\\Data\\' . $this->entity . 'SearchResultsInterface';
    }

    public function formDataProviderClass(): string
    {
        return $this->namespace . '\\Model\\DataProvider\\' . $this->entity . 'FormDataProvider';
    }

    public function controllerNamespace(): string
    {
        return $this->namespace . '\\Controller\\Adminhtml\\' . $this->entity;
    }
}
