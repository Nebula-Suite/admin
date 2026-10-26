<?php

declare(strict_types=1);

namespace Nebula\CrudGenerator\Model\Generator;

use Nebula\CrudGenerator\Model\Mapping\MappedColumn;
use Nebula\CrudGenerator\Model\Plan\CrudPlan;

class GridDefinitionBuilder
{
    public function build(CrudPlan $plan): GeneratedFile
    {
        $json = json_encode($this->toArray($plan), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
        return new GeneratedFile(
            'view/adminhtml/grid/' . $plan->gridId . '.json',
            $json . "\n",
            'json'
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(CrudPlan $plan): array
    {
        $base = $plan->route . '/' . $plan->entityUrlPath;

        return [
            'id' => $plan->gridId,
            'acl' => $plan->aclResource,
            'dataSource' => [
                'provider' => 'grid.collection',
                'config' => ['collection' => $plan->collectionAlias()],
            ],
            'settings' => [
                'pageSize' => 20,
                'pageSizes' => [10, 20, 50],
                'defaultSort' => [
                    'field' => $plan->defaultSortField,
                    'direction' => $plan->defaultSortDirection,
                ],
                'addButton' => [
                    'label' => 'Add New ' . $this->humanizeEntity($plan->entity),
                    'url' => $base . '/new',
                ],
                'massActionIdField' => $plan->primaryKey,
                'massActions' => [
                    [
                        'id' => 'delete',
                        'label' => 'Delete',
                        'url' => $base . '/massDelete',
                        'confirm' => 'Delete selected?',
                    ],
                ],
            ],
            'columns' => $this->columns($plan, $base),
        ];
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private function columns(CrudPlan $plan, string $base): array
    {
        $columns = [];
        $position = 10;
        foreach ($plan->columns as $name => $mapped) {
            if (!$mapped->inGrid()) {
                continue;
            }
            $column = [
                'label' => $this->label($mapped),
                'type' => $mapped->gridType,
                'sortable' => $mapped->gridSortable,
                'position' => $position,
            ];
            if ($mapped->gridFilter !== null) {
                $column['filter'] = $mapped->gridFilter;
                // A `select` filter needs its options or the dropdown renders
                // only "All". Booleans get a static Yes/No map; FK/select columns
                // get the option-source alias (resolved to a label map at runtime
                // by ColumnLoader) so both the filter and the cell display resolve.
                if ($mapped->gridType === 'boolean') {
                    $column['filterOptions'] = ['1' => 'Yes', '0' => 'No'];
                } elseif ($mapped->gridFilter === 'select' && $mapped->optionSource !== null) {
                    $column['filterOptionsSource'] = $mapped->optionSource;
                }
            }
            if ($mapped->gridSearchable) {
                $column['searchable'] = true;
            }
            $columns[$name] = $column;
            $position += 10;
        }
        $columns['actions'] = $this->actionsColumn($plan, $base);
        return $columns;
    }

    /**
     * @return array<string, mixed>
     */
    private function actionsColumn(CrudPlan $plan, string $base): array
    {
        $pk = $plan->primaryKey;

        return [
            'label' => '',
            'type' => 'actions',
            'actions' => [
                [
                    'label' => 'Edit',
                    'url' => $base . '/edit/' . $pk . '/{{' . $pk . '}}',
                ],
                [
                    'label' => 'Delete',
                    'url' => $base . '/delete/' . $pk . '/{{' . $pk . '}}',
                    'method' => 'post',
                    'confirm' => 'Are you sure?',
                ],
            ],
            'position' => 999,
        ];
    }

    private function label(MappedColumn $mapped): string
    {
        if ($mapped->column->comment !== null && $mapped->column->comment !== '') {
            return $mapped->column->comment;
        }
        return ucwords(str_replace('_', ' ', $mapped->column->name));
    }

    /**
     * Splits a PascalCase entity name into human-readable words, e.g.
     * "CmsBlock" -> "Cms Block".
     */
    private function humanizeEntity(string $entity): string
    {
        return (string) preg_replace('/(?<=[a-z0-9])(?=[A-Z])/', ' ', $entity);
    }
}
