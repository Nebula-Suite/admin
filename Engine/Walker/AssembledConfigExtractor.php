<?php

declare(strict_types=1);

namespace Nebula\UiBridge\Engine\Walker;

use Magento\Framework\View\Element\UiComponentInterface;

class AssembledConfigExtractor
{
    /**
     * Walk the assembled UiComponent tree and produce the flat config shape
     * the bridge engine consumes.
     *
     * Failed extraction is marked unsupported so a runtime form cannot silently
     * lose its binding or editing restrictions. Other children remain available
     * to diagnostic callers; the runtime resolver rejects a marked result.
     *
     * @return array{componentType: string, componentClass: string, config: array, children: array}
     */
    public function extract(UiComponentInterface $component): array
    {
        $children = [];
        foreach ($component->getChildComponents() as $name => $child) {
            try {
                $children[$name] = $this->extract($child);
            } catch (\Throwable) {
                // Half-prepared child — substitute a stub so the rest of the
                // walk still produces something usable. Marker emission is
                // handled downstream by the converter dispatcher.
                $children[$name] = [
                    'componentType' => 'extraction_failed',
                    'componentClass' => \get_class($child),
                    'config' => [],
                    'children' => [],
                ];
            }
        }

        $componentType = '?';
        try {
            $componentType = $component->getComponentName();
        } catch (\Throwable) {
            // A half-prepared field must not be guessed into an editable field.
            $componentType = 'extraction_failed';
        }

        $config = [];
        try {
            $config = $component->getData('config') ?? [];
        } catch (\Throwable) {
            $componentType = 'extraction_failed';
        }

        return [
            'componentType' => $componentType,
            'componentClass' => \get_class($component),
            'config' => $config,
            'children' => $children,
        ];
    }

}
