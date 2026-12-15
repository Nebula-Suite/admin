<?php

declare(strict_types=1);

namespace Nebula\Grid\Model;

use Magento\Framework\App\State;
use Nebula\Component\Model\OptionSourceResolver;

/**
 * Builds the runtime mass-action list from a grid definition.
 *
 * Mirrors {@see ColumnLoader}: for every mass action that declares
 * `additional[]` fields, each field with an `optionsSource` alias has it
 * resolved into a concrete `options` (value => label) map. Inline `options`
 * are left untouched. A `false` (disabled) massActions value yields an empty
 * list.
 *
 * Actions flagged `developerOnly` are dropped unless Magento runs in developer
 * mode, so risky operations (e.g. cache Enable/Disable) stay hidden from
 * merchants on live default/production stores.
 *
 * Extracted from {@see \Nebula\Grid\Block\Grid::getMassActions()} so the
 * option resolution is unit-testable without a rendered block.
 */
class MassActionLoader
{
    public function __construct(
        private readonly OptionSourceResolver $optionSourceResolver,
        private readonly State $appState
    ) {
    }

    /**
     * @param array<string, mixed> $definition
     * @return array<int, array<string, mixed>>
     */
    public function load(array $definition): array
    {
        $massActions = $definition['settings']['massActions'] ?? [];
        if (!is_array($massActions)) {
            return [];
        }

        $isDeveloperMode = $this->appState->getMode() === State::MODE_DEVELOPER;
        $resolved = [];

        foreach ($massActions as $action) {
            // developerOnly actions (e.g. cache Enable/Disable) are risky on a
            // live store, so they are only offered in developer mode.
            if (($action['developerOnly'] ?? false) === true && !$isDeveloperMode) {
                continue;
            }

            if (!empty($action['additional']) && is_array($action['additional'])) {
                foreach ($action['additional'] as &$field) {
                    if (!empty($field['optionsSource']) && empty($field['options'])) {
                        $field['options'] = $this->optionSourceResolver->toLabelMap(
                            (string) $field['optionsSource']
                        );
                    }
                }
                unset($field);
            }

            $resolved[] = $action;
        }

        return $resolved;
    }
}
