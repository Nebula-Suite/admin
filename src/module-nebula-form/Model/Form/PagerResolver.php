<?php

declare(strict_types=1);

namespace Nebula\Form\Model\Form;

use Magento\Framework\App\RequestInterface;
use Magento\Framework\UrlInterface;
use Nebula\Form\Model\Registry\RecordPagerRegistry;

/**
 * Resolves a form definition's optional record pager into prev/next navigation
 * data, and collects the declared context params from the request. Generic:
 * driven entirely by `settings.pager` + `settings.contextParams`, so any form
 * (not just reviews) can opt in.
 */
class PagerResolver
{
    public function __construct(
        private readonly RecordPagerRegistry $registry,
        private readonly UrlInterface $url,
        private readonly RequestInterface $request
    ) {
    }

    /**
     * @param array<string, mixed> $definition
     * @return array{prev: ?array{id: string, url: string}, next: ?array{id: string, url: string}}|null
     */
    public function resolve(array $definition, ?string $currentId): ?array
    {
        $config = $definition['settings']['pager'] ?? null;
        $provider = is_array($config) ? (string) ($config['provider'] ?? '') : '';

        if ($provider === '' || $currentId === null || $currentId === '' || !$this->registry->has($provider)) {
            return null;
        }

        $pager = $this->registry->get($provider);
        $editUrl = (string) ($config['editUrl'] ?? '');
        $idParam = (string) (
            $config['idParam']
            ?? $definition['dataSource']['config']['identifierParam']
            ?? 'id'
        );
        $context = $this->contextParams($definition);

        $build = function (?string $id) use ($editUrl, $idParam, $context): ?array {
            if ($id === null || $id === '') {
                return null;
            }
            $url = $editUrl !== ''
                ? $this->url->getUrl($editUrl, [$idParam => $id] + $context)
                : '';
            return ['id' => $id, 'url' => $url];
        };

        $prev = $build($pager->getPrevId($currentId));
        $next = $build($pager->getNextId($currentId));

        if ($prev === null && $next === null) {
            return null;
        }

        return ['prev' => $prev, 'next' => $next];
    }

    /**
     * Declared context params (e.g. ret / productId / customerId) read from the
     * current request, so they survive the save redirect and the prev/next links.
     *
     * @param array<string, mixed> $definition
     * @return array<string, string>
     */
    public function contextParams(array $definition): array
    {
        $names = $definition['settings']['contextParams'] ?? [];
        $out = [];

        foreach ((array) $names as $name) {
            $value = $this->request->getParam((string) $name);
            if ($value !== null && $value !== '' && (is_string($value) || is_numeric($value))) {
                $out[(string) $name] = (string) $value;
            }
        }

        return $out;
    }
}
