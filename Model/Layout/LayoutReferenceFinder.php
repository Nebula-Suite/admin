<?php

declare(strict_types=1);

namespace Nebula\UiTransformer\Model\Layout;

class LayoutReferenceFinder
{
    /**
     * @return array<int, array{handle: string, file: string}>
     */
    public function find(string $modulePath, string $componentName): array
    {
        $layoutDirectory = rtrim($modulePath, '/') . '/view/adminhtml/layout';
        if (!is_dir($layoutDirectory)) {
            return [];
        }

        $references = [];
        $layoutFiles = glob($layoutDirectory . '/*.xml') ?: [];

        foreach ($layoutFiles as $layoutFile) {
            $content = file_get_contents($layoutFile);
            if ($content === false || !str_contains($content, 'uiComponent')) {
                continue;
            }

            if (!preg_match('/<uiComponent[^>]+name="' . preg_quote($componentName, '/') . '"/', $content)) {
                continue;
            }

            $references[] = [
                'handle' => pathinfo($layoutFile, PATHINFO_FILENAME),
                'file' => $layoutFile,
            ];
        }

        return $references;
    }
}
