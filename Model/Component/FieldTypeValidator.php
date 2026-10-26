<?php

declare(strict_types=1);

namespace Nebula\Component\Model\Component;

use Magento\Framework\App\Area;
use Magento\Framework\App\AreaList;
use Magento\Framework\App\State;
use Nebula\Form\Block\Form;

/**
 * Rejects field types nothing can render.
 *
 * The schema's `type` accepts any lower-case identifier so a module can
 * register its own types, which means a typo — or a type from a module that is
 * not enabled here — validates clean and silently renders as a text input
 * (#349). This closes that gap at lint time: a type must be in the schema's
 * built-in enum or supported by the form's own template resolver, including
 * the legacy fieldTemplates constructor argument.
 */
class FieldTypeValidator
{
    public function __construct(
        private readonly Form $form,
        private readonly State $appState,
        private readonly AreaList $areaList
    ) {
    }

    /**
     * @param array<string, mixed> $definition decoded form definition
     * @param object $formSchema decoded form.schema.json, the built-in enum's single source
     * @return string[] error messages
     */
    public function validate(array $definition, object $formSchema): array
    {
        $builtIn = $formSchema->{'$defs'}->field->properties->type->anyOf[0]->enum ?? null;
        if (!is_array($builtIn) || $builtIn === []) {
            // Refuse to run blind: with no enum this check would accept everything
            // and read as rigour while asserting nothing.
            return ['[#] form.schema.json no longer carries the built-in field type enum at $defs/field/properties/type/anyOf/0; FieldTypeValidator cannot check anything'];
        }

        $errors = [];
        $this->walk($definition, '#', $builtIn, $errors);

        return $errors;
    }

    /**
     * @param array<string, mixed> $node
     * @param string[] $builtIn
     * @param string[] $errors
     */
    private function walk(array $node, string $pointer, array $builtIn, array &$errors): void
    {
        foreach ($node as $key => $value) {
            if (!is_array($value)) {
                continue;
            }
            if ($key === 'fields') {
                foreach ($value as $fieldKey => $field) {
                    if (!is_array($field)) {
                        continue;
                    }
                    $this->checkField((string) $fieldKey, $field, $pointer . '/fields', $builtIn, $errors);
                }
            }
            $this->walk($value, $pointer . '/' . $key, $builtIn, $errors);
        }
    }

    /**
     * @param array<string, mixed> $field
     * @param string[] $builtIn
     * @param string[] $errors
     */
    private function checkField(string $fieldKey, array $field, string $pointer, array $builtIn, array &$errors): void
    {
        // A snippet-rendered field never reaches the type dispatch.
        if (!empty($field['renderer']) || !empty($field['renderers'])) {
            return;
        }

        $type = $field['type'] ?? 'text';
        if (!is_string($type)) {
            return;
        }

        if (in_array($type, $builtIn, true)) {
            return;
        }

        // The form is injected as a proxy: CLI command registration must not
        // construct its UI dependencies before an area exists. Resolve custom
        // types through the same method as rendering, under the admin area.
        $template = $this->appState->emulateAreaCode(
            Area::AREA_ADMINHTML,
            function () use ($type): string {
                // Extensions may register templates in etc/adminhtml/di.xml.
                $this->areaList->getArea(Area::AREA_ADMINHTML)->load(Area::PART_CONFIG);
                return $this->form->getFieldTemplateOverride($type);
            }
        );
        if ($template !== '') {
            return;
        }

        $errors[] = sprintf(
            '[%s/%s/type] unregistered field type "%s": not a built-in type and no template is registered through fieldRenderers or fieldTemplates, so it would silently render as a text input',
            $pointer,
            $fieldKey,
            $type
        );
    }
}
