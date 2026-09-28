<?php

declare(strict_types=1);

namespace Nebula\UiBridge\Cache;

use Magento\Framework\App\Filesystem\DirectoryList;
use Magento\Framework\Filesystem;
use Magento\Framework\Filesystem\Directory\WriteInterface;

class DefinitionStore
{
    /** @var \Magento\Framework\Filesystem\Directory\WriteInterface */
    private WriteInterface $varDir;

    public function __construct(Filesystem $filesystem)
    {
        $this->varDir = $filesystem->getDirectoryWrite(DirectoryList::VAR_DIR);
    }

    /** @return array<string, mixed>|null */
    public function read(string $sourceModule, string $sourcePath): ?array
    {
        $rel = $this->relativePath($sourceModule, $sourcePath);
        if (!$this->varDir->isExist($rel)) {
            return null;
        }
        $raw = $this->varDir->readFile($rel);
        $data = json_decode($raw, true);
        return is_array($data) ? $data : null;
    }

    /**
     * @param array<string, mixed> $definition
     * @param int|null $sourceMtime when the component XML was last modified, so a later edit to it
     *                              can be told apart from the copy this definition was built from
     */
    public function write(string $sourceModule, string $sourcePath, array $definition, string $sourceXml, ?int $sourceMtime = null): void
    {
        $rel = $this->relativePath($sourceModule, $sourcePath);
        $generated = [
            'by' => 'nebula-ui-bridge',
            'engine' => \Nebula\UiBridge\Engine\ConverterEngine::ENGINE_VERSION,
            'at' => gmdate('c'),
            'from' => $sourceModule . '::' . basename($sourceXml),
        ];
        if ($sourceMtime !== null) {
            $generated['source_mtime'] = $sourceMtime;
        }
        $payload = ['_generated' => $generated] + $definition;
        $this->varDir->writeFile($rel, json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
    }

    private function relativePath(string $sourceModule, string $sourcePath): string
    {
        $path = ltrim($sourcePath, '/');
        if (str_ends_with($path, '.xml')) {
            $path = substr($path, 0, -4) . '.json';
        } elseif (!str_ends_with($path, '.json')) {
            $path .= '.json';
        }
        return 'nebula/' . $sourceModule . '/' . $path;
    }
}
