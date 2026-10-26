<?php

declare(strict_types=1);

namespace Nebula\Grid\Model\InlineEdit;

/**
 * Turns a grid's `editable` block into a form definition the quick-edit drawer
 * can render.
 *
 * The drawer does not have its own field renderers. It hands this definition to
 * {@see \Nebula\Form\Block\Form} through the `inline_definition` data key
 * — the same door `NebulaUiBridge` uses — and inherits the whole form layer:
 * every `field/<type>.phtml` partial, the label and error slots in `_row.phtml`,
 * the field namer, value resolution, option sources, validation attributes, and
 * each field's Alpine component.
 *
 * That inheritance is what makes the drawer worth having over an editable table
 * cell. A cell could not host a date picker, a WYSIWYG or a multiselect; a form
 * field can, and `date` in particular becomes *safe* rather than merely
 * possible, because `field/date.phtml` and `ts/fields/date.ts` already post the
 * admin locale's numeric date with a four-digit year — the D10 fix.
 *
 * Nothing here decides what may be written. The whitelist, the write ACL, the
 * partial merge and the option check all live in {@see RowEditor}, which the
 * drawer posts to unchanged.
 */
class QuickEditDefinitionBuilder
{
    /**
     * Request param the drawer carries the row id in, and therefore the
     * `identifierParam` the synthetic definition declares. `Block\Form` reads
     * the entity id straight off the request under this name, so naming it once
     * here is the whole of the wiring.
     */
    public const ROW_ID_PARAM = 'row_id';

    /** Data-provider alias registered for {@see RowFormDataProvider}. */
    public const PROVIDER_ALIAS = 'nebula.grid.row';

    /**
     * @param array<string, mixed> $gridDefinition A resolved grid definition.
     * @param array<string, array<string, mixed>> $editableColumns Column key => edit config, from Block\Grid.
     * @param array<string, array<string, mixed>> $columns The grid's columns, for label/type/options.
     * @return array<string, mixed>
     */
    public function build(array $gridDefinition, array $editableColumns, array $columns): array
    {
        $editable = is_array($gridDefinition['editable'] ?? null) ? $gridDefinition['editable'] : [];
        $fields = [];
        $position = 10;

        foreach ($editableColumns as $key => $config) {
            $fields[$key] = $this->fieldFromColumn($key, $columns[$key] ?? [], $config, $position);
            $position += 10;
        }

        // Fields that are not columns at all — a CMS block's `content`, a
        // product's `description`. The drawer has room for them and a table row
        // never did, which is most of the point of moving off the cell.
        foreach ($this->extraFields($editable) as $key => $field) {
            $field['position'] ??= $position;
            $fields[$key] = $field;
            $position += 10;
        }

        return [
            'id' => 'nebula_quick_edit_' . (string) ($gridDefinition['id'] ?? 'grid'),
            // The drawer's own ACL is checked by the controller against
            // `editable.acl`; this is carried so the Block's default-deny does
            // not reject a definition that was already authorized.
            'acl' => (string) ($editable['acl'] ?? ''),
            'dataSource' => [
                'provider' => self::PROVIDER_ALIAS,
                'config' => [
                    'identifierParam' => self::ROW_ID_PARAM,
                    // Whichever route the grid declared; RowGateway picks.
                    'repository' => (string) ($editable['repository'] ?? ''),
                    'model' => (string) ($editable['model'] ?? ''),
                    'resource' => (string) ($editable['resource'] ?? ''),
                ],
            ],
            'settings' => [
                // No save button of its own: the drawer owns its footer and
                // posts to nebula/gridEdit/save itself.
                'readOnly' => false,
            ],
            'fieldsets' => [
                'general' => ['label' => '', 'fields' => $fields],
            ],
        ];
    }

    /**
     * @param array<string, mixed> $column
     * @param array<string, mixed> $config
     * @return array<string, mixed>
     */
    private function fieldFromColumn(string $key, array $column, array $config, int $position): array
    {
        $options = $this->optionList($column, $config);

        $field = [
            // A column with no option map is a text field. Nothing else gets
            // this far: RowEditor only admits a column that is either a choice
            // or of a text type, and a grid column's `type` is a *display* type
            // whose names mostly do not correspond to form field types anyway.
            'type' => $options === [] ? 'text' : 'select',
            'label' => (string) ($column['label'] ?? ucwords(str_replace('_', ' ', $key))),
            'position' => $position,
        ];

        if ($options !== []) {
            $field['options'] = $options;
        }

        if (($config['required'] ?? false) === true) {
            $field['required'] = true;
        }

        if ((int) ($config['maxLength'] ?? 0) > 0) {
            $field['validation'] = ['max-length' => (int) $config['maxLength']];
        }

        return $field;
    }

    /**
     * Grid columns carry options as a `value => label` **map**; form fields want
     * a **list** of `{value, label}`.
     *
     * Not a formality. `field/select.phtml` reads a bare string option's *value*
     * from the string itself, so handing it a map renders every option with its
     * label as the value — a select that posts "Enabled" where the column stores
     * "1". Caught by rendering one before writing this.
     *
     * @param array<string, mixed> $column
     * @param array<string, mixed> $config
     * @return list<array{value: string, label: string}>
     */
    private function optionList(array $column, array $config): array
    {
        if (($column['type'] ?? '') === 'boolean') {
            return [
                ['value' => '1', 'label' => (string) __('Yes')],
                ['value' => '0', 'label' => (string) __('No')],
            ];
        }

        $map = $config['options'] ?? $column['filterOptions'] ?? null;

        if (!is_array($map) || $map === []) {
            return [];
        }

        $list = [];

        foreach ($map as $value => $label) {
            $list[] = ['value' => (string) $value, 'label' => (string) $label];
        }

        return $list;
    }

    /**
     * @param array<string, mixed> $editable
     * @return array<string, array<string, mixed>>
     */
    private function extraFields(array $editable): array
    {
        $extra = $editable['extraFields'] ?? [];
        $fields = [];

        if (!is_array($extra)) {
            return [];
        }

        foreach ($extra as $key => $field) {
            if (is_array($field)) {
                $fields[(string) $key] = $field;
            }
        }

        return $fields;
    }

    /**
     * The keys an inline save may write for this grid: the editable columns plus
     * any declared extra fields.
     *
     * {@see RowEditor} needs this so an extra field is not dropped as though it
     * were tampering — it is declared, just not as a column.
     *
     * @param array<string, mixed> $editable
     * @return list<string>
     */
    public function extraFieldKeys(array $editable): array
    {
        return array_keys($this->extraFields($editable));
    }
}
