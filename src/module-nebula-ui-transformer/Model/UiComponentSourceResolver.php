<?php

declare(strict_types=1);

namespace Nebula\UiTransformer\Model;

class UiComponentSourceResolver
{
    /**
     * @return array{sourcePath: string, modulePath: string, name: string, files: string[]}
     */
    public function resolve(string $path): array
    {
        $realPath = realpath($path);

        if ($realPath === false) {
            throw new \InvalidArgumentException('Source path not found: ' . $path);
        }

        if (is_file($realPath)) {
            if (pathinfo($realPath, PATHINFO_EXTENSION) !== 'xml') {
                throw new \InvalidArgumentException('Source file must be an XML file: ' . $realPath);
            }

            $modulePath = $this->detectModulePathFromFile($realPath);

            return [
                'sourcePath' => $realPath,
                'modulePath' => $modulePath,
                'name' => pathinfo($realPath, PATHINFO_FILENAME),
                'files' => [$realPath],
            ];
        }

        $files = $this->findUiComponentFiles($realPath);

        if ($files === []) {
            throw new \InvalidArgumentException(
                'No adminhtml ui_component XML files found under: ' . $realPath
            );
        }

        return [
            'sourcePath' => $realPath,
            'modulePath' => $this->detectModulePathFromDirectory($realPath, $files),
            'name' => basename($realPath),
            'files' => $files,
        ];
    }

    /**
     * @return string[]
     */
    private function findUiComponentFiles(string $directory): array
    {
        $files = [];

        if (basename($directory) === 'ui_component') {
            $files = glob($directory . '/*.xml') ?: [];
        } elseif (is_dir($directory . '/view/adminhtml/ui_component')) {
            $files = glob($directory . '/view/adminhtml/ui_component/*.xml') ?: [];
        } else {
            $iterator = new \RecursiveIteratorIterator(
                new \RecursiveDirectoryIterator($directory, \FilesystemIterator::SKIP_DOTS)
            );

            foreach ($iterator as $fileInfo) {
                if (!$fileInfo instanceof \SplFileInfo || !$fileInfo->isFile()) {
                    continue;
                }

                $filePath = $fileInfo->getRealPath();
                if ($filePath === false || pathinfo($filePath, PATHINFO_EXTENSION) !== 'xml') {
                    continue;
                }

                if (str_contains($filePath, '/view/adminhtml/ui_component/')) {
                    $files[] = $filePath;
                }
            }
        }

        sort($files);

        return array_values(array_unique($files));
    }

    /**
     * @param string[] $files
     */
    private function detectModulePathFromDirectory(string $directory, array $files): string
    {
        if (is_file($directory . '/etc/module.xml')) {
            return $directory;
        }

        if ($files !== []) {
            return $this->detectModulePathFromFile($files[0]);
        }

        return $directory;
    }

    private function detectModulePathFromFile(string $filePath): string
    {
        if (preg_match('#^(.*?)/view/adminhtml/ui_component/[^/]+\.xml$#', $filePath, $matches) === 1) {
            return $matches[1];
        }

        return dirname($filePath);
    }
}
