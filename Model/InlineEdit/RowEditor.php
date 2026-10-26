<?php

declare(strict_types=1);

namespace Nebula\Grid\Model\InlineEdit;

use Magento\Framework\Exception\LocalizedException;
use Psr\Log\LoggerInterface;
use Nebula\Component\Api\V1\DefinitionResolverInterface;
use Nebula\Component\Model\Authorization\DefinitionAccessControl;
use Nebula\Component\Model\OptionSourceResolver;

/**
 * Applies one inline row edit, and owns every rule about what an inline edit is
 * allowed to touch.
 *
 * It exists as a separate class from the controller so those rules can be tested
 * without a request, and so there is exactly one place they live. The shape is
 * deliberately the same as {@see \Nebula\Form\Controller\Adminhtml\Form\Save}
 * — resolve a definition, whitelist the posted keys against it, load through the
 * declared repository — with two differences that matter:
 *
 * 1. **The merge is partial.** A form posts every field it renders; a grid row
 *    posts the two or three columns on screen while the entity carries dozens.
 *    So this uses `addData()`, never `setData()`. Getting that backwards would
 *    blank every column the grid does not show, with no error raised anywhere —
 *    the same silent-data-loss family as D20, arriving through a different door.
 *
 * 2. **Write permission is its own resource.** Being allowed to read a grid is
 *    not being allowed to change its rows. `editable.acl` is required and is
 *    never defaulted to the grid's read `acl`.
 */
class RowEditor
{
    /**
     * Column types that become a plain text input.
     *
     * `date` is absent deliberately rather than forgotten: a posted date is
     * parsed against the admin locale's SHORT pattern, lenient parsing read
     * `2026-08-01` as year 01 and stored 2169-10-08, and a wrong date is not
     * falsy so nothing errored (D10). Dates get their own pass with the
     * serializer that fix produced. `price` is absent because the column shown
     * is rarely the column stored (scope, currency).
     */
    private const TEXT_TYPES = ['text'];

    public function __construct(
        private readonly DefinitionResolverInterface $definitionResolver,
        private readonly DefinitionAccessControl $definitionAccessControl,
        private readonly RowGateway $gateway,
        private readonly OptionSourceResolver $optionSourceResolver,
        private readonly DefaultScopeRunner $defaultScope,
        private readonly LoggerInterface $logger
    ) {
    }

    /**
     * The option map for a column, or null when it is not a choice at all.
     *
     * Editability is decided by "can an input be rendered for this?", not by the
     * column's *display* type. Those are different concerns, and conflating them
     * was a real bug: the product grid renders Status and Visibility through
     * `snippet.status_badge` / `snippet.visibility_badge`, so a type-based rule
     * locked out the two most useful edits on the grid.
     *
     * The map is reused from the column's own `filterOptions` when the edit
     * config does not override it. Those already exist for exactly these
     * columns, and re-declaring them for the editor would be two sources of
     * truth that drift.
     *
     * @param array<string, mixed> $column
     * @param array<string, mixed> $config
     * @return array<array-key, string>|null
     */
    private function optionsFor(array $column, array $config): ?array
    {
        if (($column['type'] ?? '') === 'boolean') {
            return ['1' => 'Yes', '0' => 'No'];
        }

        foreach ([$config['options'] ?? null, $column['filterOptions'] ?? null] as $candidate) {
            if (is_array($candidate) && $candidate !== []) {
                return array_map('strval', $candidate);
            }
        }

        foreach ([$config['optionsSource'] ?? null, $column['filterOptionsSource'] ?? null] as $alias) {
            if (is_string($alias) && $alias !== '') {
                $resolved = $this->optionSourceResolver->toLabelMap($alias);

                if ($resolved !== []) {
                    return array_map('strval', $resolved);
                }
            }
        }

        return null;
    }

    /**
     * @param string $gridId
     * @param string $rowId
     * @param array<string, mixed> $data Posted column => value.
     * @return array<string, mixed> The editable columns as they stand in the database after the save.
     * @throws RowEditorException
     */
    public function apply(string $gridId, string $rowId, array $data): array
    {
        $definition = $this->definitionResolver->resolve('grid', $gridId);
        $editable = $this->editableConfig($definition, $gridId);
        $columns = $this->editableColumns($definition, (string) $editable['identifierField']);

        // Fields the quick-edit drawer shows that are not grid columns at all —
        // a CMS block's `content`, a product's `description`. They are declared,
        // just not as columns, so they belong in the whitelist; without this
        // every one of them would be dropped and logged as tampering.
        foreach ($this->quickEditFields($editable) as $key => $config) {
            $columns[$key] ??= $config;
        }

        $applied = $this->whitelist($data, $columns, $gridId);

        if ($applied === []) {
            throw new RowEditorException('Nothing to save.');
        }

        $this->validate($applied, $columns);

        try {
            $saved = $this->defaultScope->run(
                function () use ($editable, $rowId, $applied): object {
                    $id = $this->castIdentifier($rowId);
                    $entity = $this->gateway->load($editable, $id);
                    // A merge, never a replace: only the posted columns change.
                    $this->gateway->merge($entity, $applied);
                    $this->gateway->save($editable, $entity);

                    // Read back rather than trust the in-memory entity. A save
                    // may normalise, truncate or recompute, and the row the
                    // admin is left looking at has to be the row that was
                    // stored.
                    return $this->gateway->load($editable, $id);
                }
            );
        } catch (LocalizedException $e) {
            throw new RowEditorException((string) $e->getMessage());
        } catch (\Throwable $e) {
            $this->logger->error('Nebula inline edit failed: ' . $e->getMessage(), [
                'exception' => $e,
                'grid_id' => $gridId,
                'row_id' => $rowId,
            ]);

            throw new RowEditorException('Could not save the row. Check the admin error log.');
        }

        $values = [];

        foreach (array_keys($columns) as $key) {
            $values[$key] = $this->gateway->valueOf($saved, $key);
        }

        return $values;
    }

    /**
     * @param array<string, mixed> $definition
     * @return array<string, mixed>
     * @throws RowEditorException
     */
    private function editableConfig(array $definition, string $gridId): array
    {
        $editable = $definition['editable'] ?? null;

        if (!is_array($editable)) {
            throw new RowEditorException('This grid is not editable.');
        }

        foreach (['identifierField', 'acl'] as $required) {
            if (($editable[$required] ?? '') === '') {
                // Fails closed and says why, matching DefinitionAccessControl:
                // an author whose grid 403s should find the reason in the log
                // rather than in this file.
                $this->logger->warning(sprintf(
                    'Nebula grid "%s" declares `editable` without `%s`; inline editing is refused.',
                    $gridId,
                    $required
                ));

                throw new RowEditorException('This grid is not editable.');
            }
        }

        if (!$this->gateway->isUsable($editable)) {
            // Fails closed rather than discovering it mid-save: a grid needs
            // either a repository or a model + resource pair.
            $this->logger->warning(sprintf(
                'Nebula grid "%s" declares `editable` with no usable repository or model/resource pair.',
                $gridId
            ));

            throw new RowEditorException('This grid is not editable.');
        }

        if (!$this->definitionAccessControl->isAllowed(['id' => $gridId, 'acl' => $editable['acl']])) {
            throw new RowEditorException('You are not allowed to edit these rows.');
        }

        return $editable;
    }

    /**
     * The columns an inline edit may write: opted in, of a supported type, and
     * not the identifier.
     *
     * @param array<string, mixed> $definition
     * @return array<string, array<string, mixed>> Column key => edit config.
     */
    private function editableColumns(array $definition, string $identifierField): array
    {
        $columns = $definition['columns'] ?? [];
        $editable = [];

        if (!is_array($columns)) {
            return [];
        }

        foreach ($columns as $key => $column) {
            $key = (string) $key;

            // The identifier is what the row is *found* by. Letting an edit
            // change it would mean the save targets one row and the response
            // describes another.
            if ($key === $identifierField || !is_array($column)) {
                continue;
            }

            $config = $column['editable'] ?? false;

            if ($config === false) {
                continue;
            }

            $config = is_array($config) ? $config : [];
            $options = $this->optionsFor($column, $config);

            // Either it is a choice with a known option set, or it is free text
            // of a type we accept. Anything else has no input we can render and
            // no value we could validate, so it stays read-only.
            if ($options === null && !in_array((string) ($column['type'] ?? ''), self::TEXT_TYPES, true)) {
                continue;
            }

            $config['__options'] = $options;
            $editable[$key] = $config;
        }

        return $editable;
    }

    /**
     * `editable.extraFields`, as validation configs.
     *
     * Only the rules this class enforces are carried over — `required` and
     * `maxLength`. The field's *type* is the drawer's business; what may be
     * written is this class's, and the two must not be inferred from each
     * other.
     *
     * @param array<string, mixed> $editable
     * @return array<string, array<string, mixed>>
     */
    private function quickEditFields(array $editable): array
    {
        $extra = $editable['extraFields'] ?? [];
        $fields = [];

        if (!is_array($extra)) {
            return [];
        }

        foreach ($extra as $key => $field) {
            if (!is_array($field)) {
                continue;
            }

            $config = [];

            if (($field['required'] ?? false) === true) {
                $config['required'] = true;
            }

            if ((int) ($field['maxLength'] ?? 0) > 0) {
                $config['maxLength'] = (int) $field['maxLength'];
            }

            $fields[(string) $key] = $config;
        }

        return $fields;
    }

    /**
     * @param array<string, mixed> $data
     * @param array<string, array<string, mixed>> $columns
     * @return array<string, mixed>
     */
    private function whitelist(array $data, array $columns, string $gridId): array
    {
        $applied = array_intersect_key($data, $columns);
        $rejected = array_diff_key($data, $columns);

        if ($rejected !== []) {
            // Not silent. A key that is not editable arrived either from a
            // tampered request or from a client that disagrees with the
            // definition, and both are worth being able to find.
            $this->logger->warning(sprintf(
                'Nebula inline edit on grid "%s" dropped non-editable column(s): %s',
                $gridId,
                implode(', ', array_map('strval', array_keys($rejected)))
            ));
        }

        return $applied;
    }

    /**
     * `required`, `maxLength`, and membership of the option set. Everything
     * past that is the repository's job — core already enforces identifier
     * uniqueness and required attributes, and a second copy of those rules here
     * would be one that drifts.
     *
     * The option check is not a UI convenience. The client renders a select, so
     * a value outside the set can only come from a request that did not come
     * from the select — and without this, "set status to 7" would be handed
     * straight to the repository.
     *
     * @param array<string, mixed> $applied
     * @param array<string, array<string, mixed>> $columns
     * @throws RowEditorException
     */
    private function validate(array $applied, array $columns): void
    {
        $errors = [];

        foreach ($applied as $key => $value) {
            $rules = $columns[$key];
            $string = is_scalar($value) ? trim((string) $value) : '';

            if (($rules['required'] ?? false) === true && $string === '') {
                $errors[$key] = 'This is a required field.';
                continue;
            }

            $maxLength = (int) ($rules['maxLength'] ?? 0);

            if ($maxLength > 0 && mb_strlen($string) > $maxLength) {
                $errors[$key] = sprintf('Please use %d characters or fewer.', $maxLength);
                continue;
            }

            $options = $rules['__options'] ?? null;

            if (is_array($options) && $string !== '' && !array_key_exists($string, $options)) {
                $errors[$key] = 'Please choose one of the available options.';
            }
        }

        if ($errors !== []) {
            throw RowEditorException::forFields($errors);
        }
    }

    /**
     * Row ids arrive as strings out of the request. Most repositories type-hint
     * int and a numeric string would be a TypeError; a genuinely string key
     * (country code, currency) must stay a string.
     */
    private function castIdentifier(string $rowId): int|string
    {
        return ctype_digit($rowId) ? (int) $rowId : $rowId;
    }
}
