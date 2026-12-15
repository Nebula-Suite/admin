<?php

declare(strict_types=1);

namespace Nebula\UiBridge\Engine;

/**
 * Reads <settings><buttons><button>…</button></buttons></settings> from a
 * listing's source XML so the bridge can emit a Nebula `settings.addButton`
 * payload.
 *
 * The button declarations get instantiated by Magento's Container at runtime,
 * but the assembled config tree is missing them under DataProviderSuppressor.
 * Pulling them straight out of the raw XML mirrors the OptionSourceExtractor
 * pattern.
 *
 * Magento URL path is typically of the form `*\/*\/new` (current route and
 * controller, "new" action). At transform time we don't know the active
 * route, so we expand `*\/*` from the component name: `multiblog_instance_listing`
 * → `multiblog/instance`. Other URL paths pass through unchanged.
 */
class ListingButtonExtractor
{
    /** @var array<string, array<string, array{label: string, url: string, class: string}>> */
    private array $byComponent = [];

    /**
     * Parse buttons out of every contributing source XML for a component name.
     *
     * @param list<string> $sourcePaths absolute paths to the contributing
     *     ui_component XML files for $componentName
     */
    public function load(string $componentName, array $sourcePaths): void
    {
        $merged = [];
        foreach ($sourcePaths as $path) {
            if (!is_file($path)) {
                continue;
            }
            foreach ($this->parseFile($path, $componentName) as $name => $btn) {
                $merged[$name] = $btn;
            }
        }
        $this->byComponent[$componentName] = $merged;
    }

    /**
     * @return array<string, array{label: string, url: string, class: string}>
     */
    public function lookup(string $componentName): array
    {
        return $this->byComponent[$componentName] ?? [];
    }

    /**
     * @return array<string, array{label: string, url: string, class: string}>
     */
    private function parseFile(string $path, string $componentName): array
    {
        $contents = (string) file_get_contents($path);
        if ($contents === '') {
            return [];
        }

        $previous = libxml_use_internal_errors(true);
        $xml = @simplexml_load_string($contents);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        if ($xml === false) {
            return [];
        }

        $buttons = [];
        foreach ($xml->xpath('/*/settings/buttons/button') ?: [] as $node) {
            /** @var \SimpleXMLElement $node */
            $name = (string) ($node['name'] ?? '');
            if ($name === '') {
                continue;
            }

            $label = '';
            foreach ($node->xpath('./label') ?: [] as $labelNode) {
                $label = trim((string) $labelNode);
                break;
            }

            $urlPath = '';
            foreach ($node->xpath('./url') ?: [] as $urlNode) {
                $urlPath = (string) ($urlNode['path'] ?? '');
                break;
            }

            $class = '';
            foreach ($node->xpath('./class') ?: [] as $classNode) {
                $class = trim((string) $classNode);
                break;
            }

            $buttons[$name] = [
                'label' => $label,
                'url'   => $this->expandUrlPath($urlPath, $componentName),
                'class' => $class,
            ];
        }

        return $buttons;
    }

    /**
     * Expand `*\/*\/<action>` URL paths by guessing route/controller from the
     * component name. `multiblog_instance_listing` + `*\/*\/new` → `multiblog/instance/new`.
     * Non-wildcard paths pass through untouched.
     */
    private function expandUrlPath(string $rawPath, string $componentName): string
    {
        if ($rawPath === '') {
            return '';
        }

        if (!str_starts_with($rawPath, '*/*/')) {
            return $rawPath;
        }

        // Drop trailing _listing / _grid / _form from the component name and
        // turn underscores into slashes.
        $base = preg_replace('/_(listing|grid|form)$/', '', $componentName);
        $base = str_replace('_', '/', (string) $base);

        $action = substr($rawPath, strlen('*/*/'));
        return $base . '/' . $action;
    }
}
