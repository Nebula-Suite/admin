<?php

declare(strict_types=1);

namespace Nebula\UiBridge\Plugin;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Nebula\Component\Api\V1\DefinitionResolverInterface;
use Nebula\Component\Exception\DefinitionNotFoundException;
use Nebula\UiBridge\Model\RuntimeDefinitionResolver;

/** The page, data, export and action endpoints all resolve the same authorized definition. */
class ResolveDefinition
{
    public function __construct(
        private readonly RuntimeDefinitionResolver $runtime,
        private readonly ScopeConfigInterface $scopeConfig,
        private readonly \Nebula\UiBridge\Model\SourceConfiguration $sources,
        private readonly \Nebula\Core\Api\V1\AdminThemeStateInterface $themeState
    ) {
    }

    public function aroundResolve(DefinitionResolverInterface $subject, callable $proceed, string $type, string $id): array
    {
        if (
            !$this->themeState->isNebulaRendering() || !in_array($type, ['grid', 'form'], true)
            || !$this->scopeConfig->isSetFlag('nebula/ui_bridge/enabled')
        ) {
            return $proceed($type, $id);
        }
        if ($this->scopeConfig->isSetFlag('nebula/ui_bridge/skip_canonical') && $this->sources->files($id) !== []) {
            return $this->runtime->resolve($type, $id);
        }
        $candidates = [$id];
        if ($type === 'form' && str_ends_with($id, '_form')) {
            $base = substr($id, 0, -5);
            $candidates[] = $base . '_edit';
            $candidates[] = $base;
        } elseif ($type === 'grid') {
            $candidates[] = preg_replace('/_(listing|grid)$/', '', $id);
        }
        foreach (array_unique($candidates) as $candidate) {
            try {
                $definition = $proceed($type, $candidate);
                if ($definition !== []) {
                    $resources = $this->requiredResources($type, (string) ($definition['id'] ?? $candidate), $id);
                    if ($resources !== []) {
                        $definition['_requiredAcl'] = array_values(array_unique(array_merge(
                            (array) ($definition['_requiredAcl'] ?? []),
                            $resources
                        )));
                    }
                    return $definition;
                }
            } catch (DefinitionNotFoundException $e) {
                // An absent canonical definition may be supplied by the bridge.
            }
        }
        return $this->runtime->resolve($type, $id);
    }

    /** Preserve source ACLs even when an endpoint is called with the canonical alias directly. */
    private function requiredResources(string $type, string $canonical, string $requested): array
    {
        $names = [$canonical, $requested];
        if ($type === 'form') {
            $names[] = preg_replace('/_(edit|form)$/', '', $canonical) . '_form';
        } elseif (!preg_match('/_(listing|grid)$/', $canonical)) {
            $names[] = $canonical . '_listing';
            $names[] = $canonical . '_grid';
        }
        $resources = [];
        foreach (array_unique($names) as $name) {
            array_push($resources, ...$this->sources->aclResources($this->sources->files($name)));
        }
        return array_values(array_unique($resources));
    }
}
