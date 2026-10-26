<?php

declare(strict_types=1);

namespace Nebula\UiTransformer\Model\Transform;

use Nebula\UiTransformer\Model\Xml\UiComponentDocument;

class FormTransformer extends AbstractTransformer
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
        $submitUrl = $this->queryString(
            $xpath,
            "//*[local-name()='dataSource']/*[local-name()='settings']/*[local-name()='submitUrl']/@path"
        );
        $title = $this->queryString(
            $xpath,
            "/*[local-name()='form']/*[local-name()='argument'][@name='data']/*[local-name()='item'][@name='label']"
        );

        if ($this->isLikelyEavForm($componentName, $submitUrl)) {
            $warnings[] = 'Potential EAV form detected. This MVP emits a simple-form draft only; manual EAV layout migration is still required.';
        }

        $fieldsets = [];
        $fieldsetNodes = $this->directChildElements($document->getRootElement(), 'fieldset');

        foreach ($fieldsetNodes as $fieldsetIndex => $fieldsetNode) {
            $fieldsetName = $fieldsetNode->getAttribute('name') ?: 'fieldset_' . ($fieldsetIndex + 1);
            $fieldsetLabel = $this->queryString(
                $xpath,
                "./*[local-name()='settings']/*[local-name()='label']",
                $fieldsetNode
            );
            $fieldsetOpen = !$this->isTruthy(
                $this->queryString($xpath, "./*[local-name()='settings']/*[local-name()='collapsible']", $fieldsetNode)
            );
            $position = (int) ($fieldsetNode->getAttribute('sortOrder') ?: (($fieldsetIndex + 1) * 10));

            $fields = [];
            $fieldNodes = $xpath->query(".//*[local-name()='field']", $fieldsetNode);
            if (!$fieldNodes instanceof \DOMNodeList || $fieldNodes->count() === 0) {
                $warnings[] = sprintf('Fieldset "%s" has no transformable <field> nodes.', $fieldsetName);
            }

            foreach ($fieldNodes as $fieldIndex => $fieldNode) {
                if (!$fieldNode instanceof \DOMElement) {
                    continue;
                }

                $fieldData = $this->transformField($fieldNode, $xpath, $fieldIndex, $warnings);
                $fieldKey = $fieldData['key'];
                unset($fieldData['key']);
                $fields[$fieldKey] = $fieldData;
            }

            $fieldsets[$fieldsetName] = [
                'label' => $fieldsetLabel,
                'position' => $position,
                'open' => $fieldsetOpen,
                'fields' => $fields,
            ];
        }

        if ($fieldsets === []) {
            $warnings[] = 'No direct <fieldset> nodes were found. Nested container-only forms are not yet supported.';
        }

        $layout = $this->buildLayout($fieldsets);

        return [
            'componentName' => $componentName,
            'draftType' => 'form',
            'jsonDirectory' => 'form',
            'json' => [
                'id' => $componentName,
                'dataSource' => [
                    'provider' => 'TODO_NEBULA_PROVIDER_CLASS',
                    'config' => [
                        'identifierParam' => $requestFieldName ?: 'id',
                        'primaryFieldName' => $primaryFieldName ?: $requestFieldName ?: 'id',
                        'originalUiDataProvider' => $providerClass,
                    ],
                ],
                'settings' => array_filter([
                    'title' => $title !== '' ? $title : $this->humanize($componentName),
                    'identifierField' => $primaryFieldName ?: $requestFieldName ?: 'id',
                    'backUrl' => $this->deriveBackUrl($submitUrl),
                    'saveUrl' => $submitUrl,
                ], static fn (mixed $value): bool => $value !== ''),
                'layout' => $layout,
                'fieldsets' => $fieldsets,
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
    private function transformField(
        \DOMElement $fieldNode,
        \DOMXPath $xpath,
        int $fieldIndex,
        array &$warnings
    ): array {
        $originalName = $fieldNode->getAttribute('name');
        $dataScope = $this->queryString($xpath, "./*[local-name()='settings']/*[local-name()='dataScope']", $fieldNode);
        $key = $dataScope !== '' ? $dataScope : $originalName;

        $label = $this->queryString($xpath, "./*[local-name()='settings']/*[local-name()='label']", $fieldNode);
        $notice = $this->queryString($xpath, "./*[local-name()='settings']/*[local-name()='notice']", $fieldNode);
        $tooltip = $this->queryString($xpath, "./*[local-name()='settings']/*[local-name()='tooltip']/*[local-name()='description']", $fieldNode);
        $formElement = $fieldNode->getAttribute('formElement');
        $dataType = $this->queryString($xpath, "./*[local-name()='settings']/*[local-name()='dataType']", $fieldNode);
        $visible = $this->queryString($xpath, "./*[local-name()='settings']/*[local-name()='visible']", $fieldNode);
        $disabled = $this->queryString(
            $xpath,
            "./*[local-name()='argument'][@name='data']/*[local-name()='item'][@name='disabled']",
            $fieldNode
        );
        $default = $this->queryString(
            $xpath,
            "./*[local-name()='argument'][@name='data']/*[local-name()='item'][@name='config']/*[local-name()='item'][@name='default']",
            $fieldNode
        );
        $prefer = $this->queryString(
            $xpath,
            "./*[local-name()='formElements']/*[local-name()='checkbox']/*[local-name()='settings']/*[local-name()='prefer']",
            $fieldNode
        );
        $optionsSource = $this->queryString(
            $xpath,
            ".//*[local-name()='settings']/*[local-name()='options']/@class",
            $fieldNode
        );
        $position = (int) ($fieldNode->getAttribute('sortOrder') ?: (($fieldIndex + 1) * 10));
        $validation = $this->mapValidationRules($xpath, $fieldNode, $warnings);
        $type = $this->mapFieldType($formElement, $dataType, $prefer, $visible);

        $field = [
            'key' => $key,
            'label' => $label !== '' ? $label : $this->humanize($key),
            'type' => $type,
            'position' => $position,
        ];

        if ($optionsSource !== '') {
            $field['optionsSource'] = $optionsSource;
        }

        if ($default !== '') {
            $field['default'] = is_numeric($default) ? (float) $default : $default;
        }

        if ($notice !== '') {
            $field['note'] = $notice;
        } elseif ($tooltip !== '') {
            $field['note'] = $tooltip;
        }

        if ($this->isTruthy($disabled)) {
            $field['disabled'] = true;
        }

        if (!empty($validation['required'])) {
            $field['required'] = true;
        }

        if ($validation !== []) {
            $field['validation'] = $validation;
        }

        return $field;
    }

    private function mapFieldType(
        string $formElement,
        string $dataType,
        string $prefer,
        string $visible
    ): string {
        if ($visible !== '' && !$this->isTruthy($visible)) {
            return 'hidden';
        }

        if ($formElement === 'checkbox') {
            return $prefer === 'toggle' || $dataType === 'boolean' ? 'toggle' : 'checkbox';
        }

        return match ($formElement) {
            'multiselect' => 'multiselect',
            'select' => 'select',
            'textarea' => 'textarea',
            'wysiwyg' => 'wysiwyg',
            'date' => 'date',
            'input' => $dataType === 'number' || $dataType === 'int' ? 'number' : 'text',
            default => $dataType === 'date' ? 'date' : 'text',
        };
    }

    /**
     * @param array<string, array<string, mixed>> $fieldsets
     * @return array<int, array<string, mixed>>
     */
    private function buildLayout(array $fieldsets): array
    {
        $layout = [];

        foreach ($fieldsets as $fieldsetName => $fieldset) {
            $layout[] = [
                'id' => $fieldsetName . '_row',
                'type' => 'row',
                'children' => [
                    [
                        'id' => $fieldsetName . '_column',
                        'type' => 'column',
                        'children' => [
                            [
                                'id' => $fieldsetName . '_section',
                                'type' => 'section',
                                'label' => $fieldset['label'] ?? '',
                                'open' => $fieldset['open'] ?? true,
                                'fields' => array_keys($fieldset['fields'] ?? []),
                            ],
                        ],
                    ],
                ],
            ];
        }

        return $layout;
    }
}
