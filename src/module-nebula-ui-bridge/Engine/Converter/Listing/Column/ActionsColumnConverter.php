<?php

declare(strict_types=1);

namespace Nebula\UiBridge\Engine\Converter\Listing\Column;

use Nebula\UiBridge\Api\NodeConverterInterface;
use Nebula\UiBridge\Engine\ConverterContext;
use Nebula\UiBridge\Engine\NodeContext;
use Nebula\UiBridge\Engine\NodeResult;

class ActionsColumnConverter implements NodeConverterInterface
{
    public function supports(NodeContext $node): bool
    {
        return $node->componentType === 'actions'
            || $node->componentType === 'column.actions';
    }

    public function convert(NodeContext $node, ConverterContext $ctx): NodeResult
    {
        $cfg = $node->config;
        // Some modules nest URL paths under data/config rather than at the
        // assembled-config root (depending on how their <argument name="data">
        // gets flattened). Try both.
        $inner = $cfg['data']['config'] ?? [];
        $idField = $cfg['indexField'] ?? $inner['indexField'] ?? 'id';
        // Magento defaults to literal 'id' when urlEntityParamName is unset.
        $entityParam = $cfg['urlEntityParamName']
            ?? $inner['urlEntityParamName']
            ?? 'id';

        $actions = [];
        $urlPathMap = ['editUrlPath' => 'Edit', 'viewUrlPath' => 'View', 'deleteUrlPath' => 'Delete'];
        foreach ($urlPathMap as $key => $label) {
            $path = $cfg[$key] ?? $inner[$key] ?? null;
            if ($path !== null && $path !== '') {
                $actions[] = [
                    'label' => $label,
                    'url' => $path . '/' . $entityParam . '/{{' . $idField . '}}',
                ];
            }
        }

        $col = [
            'label' => $cfg['label'] ?? 'Actions',
            'type' => 'actions',
            'sortable' => false,
            'actions' => $actions,
        ];

        // When XML doesn't carry inline URL paths (most Magento listings don't —
        // they encode action URLs entirely in PHP), pass the column class FQCN
        // through so the Nebula renderer can invoke prepareDataSource() at render
        // time and extract URLs per row. Skip the generic base class; only forward
        // module-specific subclasses.
        // One list, shared with AbstractColumnConverter: two copies of the same judgement are how
        // a rule drifts apart from itself.
        if (
            $node->componentClass !== ''
            && !in_array($node->componentClass, AbstractColumnConverter::GENERIC_COLUMN_CLASSES, true)
        ) {
            $col['_magentoColumnClass'] = $node->componentClass;
            $col['_indexField'] = $idField;
            // Magento's prepareDataSource keys actions under the column name —
            // typically 'actions' but pass through whatever the XML used.
            $col['_actionsKey'] = $node->name !== '' ? $node->name : 'actions';
        }

        if (isset($cfg['sortOrder'])) {
            $col['position'] = (int) $cfg['sortOrder'];
        }

        return new NodeResult($col);
    }
}
