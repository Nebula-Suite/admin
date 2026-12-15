<?php

declare(strict_types=1);

namespace Nebula\UiTransformer\Model\Transform;

use Nebula\UiTransformer\Model\Xml\UiComponentDocument;

class ListingTransformer extends AbstractTransformer
{
    /**
     * @return array<string, mixed>
     */
    public function transform(UiComponentDocument $document): array
    {
        $xpath = $document->getXPath();
        $warnings = [];
        $componentName = $document->getComponentName();

        $providerClass = $this->queryString($xpath, "//*[local-name()='dataProvider']/@class");
        $requestFieldName = $this->queryString(
            $xpath,
            "//*[local-name()='dataProvider']/*[local-name()='settings']/*[local-name()='requestFieldName']"
        );
        $primaryFieldName = $this->queryString(
            $xpath,
            "//*[local-name()='dataProvider']/*[local-name()='settings']/*[local-name()='primaryFieldName']"
        );
        $acl = $this->queryString($xpath, "//*[local-name()='dataSource']/*[local-name()='aclResource']");
        $addButtonLabel = $this->queryString(
            $xpath,
            "/*[local-name()='listing']/*[local-name()='settings']/*[local-name()='buttons']/*[local-name()='button'][@name='add']/*[local-name()='label']"
        );
        $addButtonUrl = $this->queryString(
            $xpath,
            "/*[local-name()='listing']/*[local-name()='settings']/*[local-name()='buttons']/*[local-name()='button'][@name='add']/*[local-name()='url']/@path"
        );

        $massActions = [];
        $massActionNodes = $xpath->query(
            "//*[local-name()='listingToolbar']/*[local-name()='massaction']/*[local-name()='action']"
        );

        if ($massActionNodes instanceof \DOMNodeList) {
            foreach ($massActionNodes as $massActionNode) {
                if (!$massActionNode instanceof \DOMElement) {
                    continue;
                }

                $label = $this->queryString(
                    $xpath,
                    "./*[local-name()='settings']/*[local-name()='label']",
                    $massActionNode
                );
                $url = $this->queryString(
                    $xpath,
                    "./*[local-name()='settings']/*[local-name()='url']/@path",
                    $massActionNode
                );

                if ($url === '') {
                    $warnings[] = sprintf(
                        'Mass action "%s" uses a callback or unsupported config and requires manual migration.',
                        $massActionNode->getAttribute('name')
                    );
                    continue;
                }

                $massActions[] = [
                    'label' => $label !== '' ? $label : $this->humanize($massActionNode->getAttribute('name')),
                    'url' => $url,
                ];
            }
        }

        $columns = [];
        $defaultSort = [];
        $columnsRoot = $xpath->query("/*[local-name()='listing']/*[local-name()='columns']")->item(0);
        if ($columnsRoot instanceof \DOMElement) {
            foreach ($this->directChildElements($columnsRoot) as $columnIndex => $columnNode) {
                if ($columnNode->localName === 'settings') {
                    continue;
                }

                if ($columnNode->localName === 'selectionsColumn') {
                    continue;
                }

                $columnData = $this->transformColumn($columnNode, $xpath, $columnIndex, $warnings);
                $columnKey = $columnNode->getAttribute('name');
                $columns[$columnKey] = $columnData;

                if ($defaultSort === [] && !empty($columnData['_transform']['sorting'])) {
                    $defaultSort = [
                        'field' => $columnKey,
                        'direction' => $columnData['_transform']['sorting'],
                    ];
                }

                unset($columns[$columnKey]['_transform']);
            }
        } else {
            $warnings[] = 'No <columns> node found.';
        }

        $settings = [
            'pageSize' => 20,
            'pageSizes' => [10, 20, 50],
            'massActions' => $massActions !== [],
        ];

        if ($addButtonUrl !== '') {
            $settings['addButton'] = [
                'label' => $addButtonLabel !== '' ? $addButtonLabel : 'Add',
                'url' => $addButtonUrl,
            ];
        }

        if ($defaultSort !== []) {
            $settings['defaultSort'] = $defaultSort;
        }

        return [
            'componentName' => $componentName,
            'draftType' => 'grid',
            'jsonDirectory' => 'grid',
            'json' => [
                'id' => $componentName,
                'acl' => $acl,
                'dataSource' => [
                    'provider' => 'TODO_NEBULA_PROVIDER_CLASS',
                    'config' => [
                        'requestFieldName' => $requestFieldName ?: 'id',
                        'primaryFieldName' => $primaryFieldName ?: $requestFieldName ?: 'id',
                        'originalUiDataProvider' => $providerClass,
                    ],
                ],
                'settings' => $settings,
                'columns' => $columns,
                'massActions' => $massActions,
                '_meta' => [
                    'transformer' => 'Nebula_UiTransformer',
                    'sourceFile' => $document->getFilePath(),
                    'sourceRoot' => $document->getRootName(),
                    'warnings' => $warnings,
                ],
            ],
            'warnings' => $warnings,
        ];
    }

    /**
     * @param list<string> $warnings
     * @return array<string, mixed>
     */
    private function transformColumn(
        \DOMElement $columnNode,
        \DOMXPath $xpath,
        int $columnIndex,
        array &$warnings
    ): array {
        $name = $columnNode->getAttribute('name');
        $label = $this->queryString($xpath, "./*[local-name()='settings']/*[local-name()='label']", $columnNode);
        $filter = $this->queryString($xpath, "./*[local-name()='settings']/*[local-name()='filter']", $columnNode);
        $dataType = $this->queryString($xpath, "./*[local-name()='settings']/*[local-name()='dataType']", $columnNode);
        $sortable = $this->queryString($xpath, "./*[local-name()='settings']/*[local-name()='sortable']", $columnNode);
        $sorting = $this->queryString($xpath, "./*[local-name()='settings']/*[local-name()='sorting']", $columnNode);
        $visible = $this->queryString($xpath, "./*[local-name()='settings']/*[local-name()='visible']", $columnNode);
        $optionsSource = $this->queryString($xpath, "./*[local-name()='settings']/*[local-name()='options']/@class", $columnNode);
        $position = (int) ($columnNode->getAttribute('sortOrder') ?: (($columnIndex + 1) * 10));

        if ($columnNode->localName === 'actionsColumn') {
            $warnings[] = sprintf('Actions column "%s" requires manual action mapping.', $name);

            return [
                'label' => '',
                'type' => 'actions',
                'position' => $position,
                'actions' => [],
                '_transform' => [
                    'sorting' => '',
                ],
            ];
        }

        $column = [
            'label' => $label !== '' ? $label : $this->humanize($name),
            'type' => $this->mapColumnType($columnNode, $dataType),
            'position' => $position,
            'sortable' => $sortable === '' ? true : $this->isTruthy($sortable),
        ];

        $mappedFilter = $this->mapFilter($filter);
        if ($mappedFilter !== null) {
            $column['filter'] = $mappedFilter;
        }

        if ($optionsSource !== '') {
            $column['filterOptionsSource'] = $optionsSource;
        }

        if ($mappedFilter === 'text') {
            $column['searchable'] = true;
        }

        if ($visible !== '' && !$this->isTruthy($visible)) {
            $column['visible'] = false;
        }

        return $column + [
            '_transform' => [
                'sorting' => in_array(strtolower($sorting), ['asc', 'desc'], true) ? strtolower($sorting) : '',
            ],
        ];
    }

    private function mapFilter(string $filter): ?string
    {
        return match ($filter) {
            'text' => 'text',
            'textRange' => 'range',
            'dateRange' => 'date',
            'select' => 'select',
            default => null,
        };
    }

    private function mapColumnType(\DOMElement $columnNode, string $dataType): string
    {
        $component = $columnNode->getAttribute('component');
        $class = $columnNode->getAttribute('class');

        if ($dataType === 'date' || str_contains($component, '/date') || str_contains($class, 'Date')) {
            return 'date';
        }

        return 'text';
    }
}
