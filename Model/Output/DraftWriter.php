<?php

declare(strict_types=1);

namespace Nebula\UiTransformer\Model\Output;

use Magento\Framework\Filesystem\Driver\File;

class DraftWriter
{
    public function __construct(
        private readonly File $fileDriver
    ) {
    }

    /**
     * @param array<string, mixed> $source
     * @param array<int, array<string, mixed>> $components
     */
    public function write(string $outputDirectory, array $source, array $components): void
    {
        $this->fileDriver->createDirectory($outputDirectory);

        foreach ($components as $component) {
            $jsonPath = $outputDirectory . '/' . $component['jsonPath'];
            $this->fileDriver->createDirectory(dirname($jsonPath));
            $this->fileDriver->filePutContents(
                $jsonPath,
                json_encode($component['json'], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . PHP_EOL
            );

            foreach ($component['layoutDrafts'] as $layoutDraft) {
                $layoutPath = $outputDirectory . '/' . $layoutDraft['path'];
                $this->fileDriver->createDirectory(dirname($layoutPath));
                $this->fileDriver->filePutContents($layoutPath, $layoutDraft['content']);
            }
        }

        $this->fileDriver->filePutContents(
            $outputDirectory . '/README.md',
            $this->buildReadme($source, $components)
        );
    }

    /**
     * @param array<string, mixed> $source
     * @param array<int, array<string, mixed>> $components
     */
    private function buildReadme(array $source, array $components): string
    {
        $lines = [
            '# Nebula UI Transformer Output',
            '',
            'Source path: `' . $source['sourcePath'] . '`',
            'Module path: `' . $source['modulePath'] . '`',
            '',
            'This output is intentionally written outside active module directories.',
            'Treat it as a draft migration pack: review, edit, then copy only the pieces you want.',
            '',
            '## Components',
            '',
        ];

        foreach ($components as $component) {
            $lines[] = '- `' . $component['componentName'] . '` [' . $component['draftType'] . ']';
            $lines[] = '  JSON: `' . $component['jsonPath'] . '`';

            foreach ($component['layoutPaths'] as $layoutPath) {
                $lines[] = '  Layout: `' . $layoutPath . '`';
            }

            foreach ($component['warnings'] as $warning) {
                $lines[] = '  Warning: ' . $warning;
            }

            $lines[] = '';
        }

        return implode(PHP_EOL, $lines) . PHP_EOL;
    }
}
