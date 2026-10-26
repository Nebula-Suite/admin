<?php

declare(strict_types=1);

namespace Nebula\Component\Model\Css;

use Magento\Framework\App\Filesystem\DirectoryList;
use Magento\Framework\Component\ComponentRegistrar;
use Magento\Framework\Component\ComponentRegistrarInterface;

/**
 * Where the install-built admin stylesheet lives, and whether it exists.
 *
 * `bin/magento nebula:css:build` compiles the theme's stylesheet with every
 * enabled module's admin markup scanned and writes it to `pub/media/nebula/
 * app.css`. When that file exists the root template serves it instead of the
 * packaged `css/dist/app.css`; when it does not, nothing changes. This class
 * is the one place that knows the paths, so the command, the template, the
 * doctor and `nebula:css:check` agree on them.
 */
class ProjectStylesheet
{
    /** Relative to pub/media. */
    public const RELATIVE_OUTPUT = 'nebula/app.css';

    private const RELATIVE_MANIFEST = 'nebula/app.css.json';

    /** Relative to var/. The generated Tailwind entry the build compiles. */
    private const RELATIVE_ENTRY = 'nebula/css/app.entry.css';

    public function __construct(
        private readonly DirectoryList $directoryList,
        private readonly ComponentRegistrarInterface $componentRegistrar,
        private readonly string $themePath = 'adminhtml/Nebula/backend'
    ) {
    }

    /** The theme's `web/` directory — where build-css.mjs and node_modules live — or null when the theme is not registered. */
    public function themeWebDir(): ?string
    {
        $dir = $this->componentRegistrar->getPath(ComponentRegistrar::THEME, $this->themePath);

        return $dir === null ? null : $dir . '/web';
    }

    public function entryPath(): string
    {
        return $this->directoryList->getPath(DirectoryList::VAR_DIR) . '/' . self::RELATIVE_ENTRY;
    }

    public function outputPath(): string
    {
        return $this->directoryList->getPath(DirectoryList::MEDIA) . '/' . self::RELATIVE_OUTPUT;
    }

    public function manifestPath(): string
    {
        return $this->directoryList->getPath(DirectoryList::MEDIA) . '/' . self::RELATIVE_MANIFEST;
    }

    public function isBuilt(): bool
    {
        return is_file($this->outputPath());
    }

    public function mtime(): ?int
    {
        $mtime = $this->isBuilt() ? @filemtime($this->outputPath()) : false;

        return $mtime === false ? null : $mtime;
    }

    /**
     * What the last build recorded, or null when there is no build (or no manifest).
     *
     * @return array<string, mixed>|null
     */
    public function manifest(): ?array
    {
        if (!is_file($this->manifestPath())) {
            return null;
        }

        $decoded = json_decode((string) @file_get_contents($this->manifestPath()), true);

        return is_array($decoded) ? $decoded : null;
    }

    /**
     * @param array<string, mixed> $data
     */
    public function writeManifest(array $data): void
    {
        file_put_contents(
            $this->manifestPath(),
            json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n"
        );
    }

    /** Back to the packaged stylesheet. True when something was removed. */
    public function remove(): bool
    {
        $removed = false;
        foreach ([$this->outputPath(), $this->manifestPath()] as $file) {
            if (is_file($file)) {
                $removed = @unlink($file) || $removed;
            }
        }

        return $removed;
    }
}
