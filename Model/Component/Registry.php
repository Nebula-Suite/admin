<?php

declare(strict_types=1);

namespace Nebula\Component\Model\Component;

use Magento\Framework\App\CacheInterface;
use Magento\Framework\App\State;
use Magento\Framework\Exception\FileSystemException;
use Magento\Framework\Filesystem\Driver\File as FileDriver;
use Magento\Framework\Module\Dir\Reader as DirReader;
use Magento\Framework\Module\ModuleListInterface;
use Magento\Framework\Serialize\Serializer\Json;
use Psr\Log\LoggerInterface;
use Nebula\Component\Model\Cache\Type\NebulaDefinitions;
use Nebula\Component\Model\Definition\Resolver;

/**
 * Registry of Nebula Content components.
 *
 * Scans every enabled module for view/adminhtml/component/<name>.json, deep-merges
 * same-named definitions in module load (sequence) order so downstream modules can
 * overlay upstream ones, and sorts by sortOrder. Definitions are trusted at runtime;
 * schema validation happens at dev time via `bin/magento nebula:lint`.
 *
 * Part of the FREE Nebula component contract (Nebula_Component), so the storefront
 * rendering engine can discover components without the paid Nebula CMS package.
 */
class Registry
{
    /** @var array<string, array<string, mixed>>|null */
    private ?array $components = null;

    /** Cache key prefix; the module hash is folded in so an enabled module invalidates it. */
    private const CACHE_KEY = 'nebula_component_registry_';

    public function __construct(
        private readonly DirReader $dirReader,
        private readonly FileDriver $fileDriver,
        private readonly ModuleListInterface $moduleList,
        private readonly DefinitionFactory $definitionFactory,
        private readonly LoggerInterface $logger,
        private readonly CacheInterface $cache,
        private readonly Json $json,
        private readonly State $appState,
        private readonly Resolver $resolver
    ) {
    }

    /**
     * All component definitions as raw arrays, keyed by name, sorted by sortOrder.
     *
     * @return array<string, array<string, mixed>>
     */
    public function getAll(): array
    {
        if ($this->components === null) {
            $this->load();
        }

        return $this->components;
    }

    /**
     * Raw definition array for one component, or null.
     *
     * @return array<string, mixed>|null
     */
    public function get(string $name): ?array
    {
        return $this->getAll()[$name] ?? null;
    }

    /**
     * Typed definitions, keyed by name.
     *
     * @return array<string, Definition>
     */
    public function getDefinitions(): array
    {
        $definitions = [];
        foreach ($this->getAll() as $name => $data) {
            $definitions[$name] = $this->definitionFactory->create(['data' => $data]);
        }

        return $definitions;
    }

    public function getDefinition(string $name): ?Definition
    {
        $data = $this->get($name);

        return $data === null ? null : $this->definitionFactory->create(['data' => $data]);
    }

    /**
     * Components grouped by category (e.g. for the canvas panel). System components are excluded.
     *
     * @return array<string, array<string, array<string, mixed>>>
     */
    public function getByCategory(): array
    {
        $grouped = [];
        foreach ($this->getAll() as $name => $component) {
            if (!empty($component['isSystem'])) {
                continue;
            }
            $category = $component['category'] ?? 'general';
            $grouped[$category][$name] = $component;
        }

        return $grouped;
    }

    private function load(): void
    {
        // Developer mode resolves live every time, so editing a component JSON shows up on the next
        // request. Same rule the definition Resolver follows, and for the same reason: a cached
        // palette in developer mode is a component you cannot iterate on.
        if ($this->safeGetMode() === State::MODE_DEVELOPER) {
            $this->scan();

            return;
        }

        $key = self::CACHE_KEY . sha1($this->resolver->modulesHash());

        $payload = $this->cache->load($key);
        if (is_string($payload) && $payload !== '') {
            try {
                $decoded = $this->json->unserialize($payload);
                if (is_array($decoded)) {
                    $this->components = $decoded;

                    return;
                }
            } catch (\Throwable) {
                // Corrupted entry: fall through and rebuild rather than serving a broken palette.
            }
        }

        $this->scan();

        $this->cache->save(
            $this->json->serialize($this->components),
            $key,
            [NebulaDefinitions::CACHE_TAG],
            null
        );
    }

    /**
     * Mode, or default when the area has not been set yet.
     *
     * `State::getMode()` throws before an area is known, which happens during setup and in some CLI
     * paths. Treating that as default mode means the palette caches rather than failing.
     */
    private function safeGetMode(): string
    {
        try {
            return $this->appState->getMode();
        } catch (\Throwable) {
            return State::MODE_DEFAULT;
        }
    }

    private function scan(): void
    {
        $this->components = [];

        foreach ($this->moduleList->getNames() as $moduleName) {
            $moduleDir = $this->dirReader->getModuleDir('', $moduleName);
            $dir = $moduleDir . '/view/adminhtml/component';

            try {
                if (!$this->fileDriver->isDirectory($dir)) {
                    continue;
                }

                foreach ($this->fileDriver->readDirectory($dir) as $filePath) {
                    if (!str_ends_with($filePath, '.json')) {
                        continue;
                    }

                    $parsed = json_decode($this->fileDriver->fileGetContents($filePath), true);

                    if (!is_array($parsed) || empty($parsed['name'])) {
                        $this->logger->warning('Skipping invalid Nebula Content component definition.', [
                            'file' => $filePath,
                        ]);
                        continue;
                    }

                    $name = (string) $parsed['name'];
                    $this->components[$name] = isset($this->components[$name])
                        ? array_replace_recursive($this->components[$name], $parsed)
                        : $parsed;
                }
            } catch (FileSystemException $e) {
                $this->logger->warning('FileSystemException while loading component definitions.', [
                    'module' => $moduleName,
                    'directory' => $dir,
                    'exception' => $e->getMessage(),
                ]);
                continue;
            }
        }

        uasort($this->components, static function (array $a, array $b): int {
            return ($a['sortOrder'] ?? 999) <=> ($b['sortOrder'] ?? 999);
        });
    }
}
