<?php

declare(strict_types=1);

namespace Nebula\CrudGenerator\Model\Generator;

use Nebula\CrudGenerator\Model\Mapping\MappedColumn;
use Nebula\CrudGenerator\Model\Plan\CrudPlan;

class FormDefinitionBuilder
{
    public function build(CrudPlan $plan): GeneratedFile
    {
        $json = json_encode($this->toArray($plan), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
        return new GeneratedFile(
            'view/adminhtml/form/' . $plan->formId . '.json',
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
            'id' => $plan->formId,
            'acl' => $plan->aclResource,
            'route' => $plan->route . '_' . $plan->entityUrlPath . '_edit',
            'dataSource' => [
                'provider' => $plan->formProviderAlias(),
                'config' => ['identifierParam' => $plan->primaryKey],
            ],
            'settings' => [
                'title' => $plan->entity,
                'identifierField' => $plan->primaryKey,
                'backUrl' => $base . '/index',
                'saveUrl' => $base . '/save',
                'deleteUrl' => $base . '/delete',
            ],
            'fieldsets' => [
                'general' => [
                    'label' => 'General',
                    'position' => 10,
                    'open' => true,
                    'fields' => $this->fields($plan),
                ],
            ],
        ];
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private function fields(CrudPlan $plan): array
    {
        $fields = [];
        $position = 10;
        foreach ($plan->columns as $name => $mapped) {
            if (!$mapped->inForm()) {
                continue;
            }
            $field = [
                'label' => $this->label($mapped),
                'type' => $mapped->formField,
                'position' => $position,
            ];
            if ($this->isRequired($mapped)) {
                $field['required'] = true;
            }
            if ($mapped->formReadonly) {
                $field['readonly'] = true;
            }
            if ($mapped->formDisableOnEdit) {
                $field['disableOnEdit'] = true;
            }
            if ($mapped->formField === 'select') {
                if ($mapped->optionSource !== null) {
                    $field['optionsSource'] = $mapped->optionSource;
                } else {
                    $field['options'] = [];
                }
            }
            $fields[$name] = $field;
            $position += 10;
        }
        return $fields;
    }

    /**
     * @return string[]
     */
    public function foreignKeysNeedingSource(CrudPlan $plan): array
    {
        $names = [];
        foreach ($plan->columns as $name => $mapped) {
            if ($mapped->inForm() && $mapped->formField === 'select' && $mapped->optionSource === null) {
                $names[] = $name;
            }
        }
        return $names;
    }

    private function isRequired(MappedColumn $mapped): bool
    {
        // A hidden field (including an auto-increment identity PK) or a toggle is
        // never "required". A merchant-supplied (non-identity) PK is rendered as a
        // visible, non-nullable field, so it falls through to the general rule and
        // is correctly marked required — a record cannot be created without it.
        if (in_array($mapped->formField, ['hidden', 'toggle'], true)) {
            return false;
        }
        return !$mapped->column->nullable;
    }

    private function label(MappedColumn $mapped): string
    {
        if ($mapped->column->comment !== null && $mapped->column->comment !== '') {
            return $mapped->column->comment;
        }
        return ucwords(str_replace('_', ' ', $mapped->column->name));
    }
}
