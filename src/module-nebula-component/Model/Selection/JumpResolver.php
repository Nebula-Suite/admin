<?php

declare(strict_types=1);

namespace Nebula\Component\Model\Selection;

use Magento\Framework\AuthorizationInterface;
use Nebula\Component\Api\V1\JumpSourceInterface;
use Nebula\Component\Api\V1\SelectionSourceInterface;

/**
 * Turns a pasted admin URL, an increment id or a SKU into the record it names, for the Cmd-K jump.
 *
 * Every hit comes from a registered selection source and is returned only when the admin may use
 * that source, checked against the resource the source declares: the same single declaration the
 * search endpoint and the palette read. A source the role lacks is not even queried.
 *
 * `$routes` maps an admin route (front name, controller, action) and the parameter carrying the
 * entity id to a source alias. Each module fills it for the sources it owns, beside its
 * `recordSources` entries. The idea comes from BigBridge QuickNav (MIT); no QuickNav code was copied.
 */
class JumpResolver
{
    /** Hits returned per query. Several documents can share an increment id across stores. */
    private const MAX_HITS = 5;

    /** Longest term tried as a number: a SKU is at most 64 characters. */
    private const MAX_NUMBER_LENGTH = 64;

    /**
     * Matches the secret key segment in both forms: the per session hash, and the
     * `$route/controller/action$` placeholder a cached menu URL carries, which has slashes inside.
     */
    private const KEY_SEGMENT = '#/key/(\$[^$]*\$|[^/]+)(?=/|$)#';

    /**
     * @param SelectionSourceRegistry $registry
     * @param AuthorizationInterface $authorization
     * @param array<string, array{path?: string, param?: string, source?: string}> $routes
     */
    public function __construct(
        private readonly SelectionSourceRegistry $registry,
        private readonly AuthorizationInterface $authorization,
        private readonly array $routes = []
    ) {
    }

    /**
     * The records the query names that this admin may open, each as its source alias and row.
     *
     * A query that parses as a mapped admin URL is answered from that URL alone; anything else is
     * tried as an exact number against every mapped source that supports it.
     *
     * @param string $query
     * @return array<int, array{source: string, item: array<string, mixed>}>
     */
    public function resolve(string $query): array
    {
        $query = trim($query);
        if ($query === '') {
            return [];
        }

        $target = $this->parseUrl($query);
        if ($target !== null) {
            $id = $target['id'];

            return $this->hits($target['source'], static fn (SelectionSourceInterface $source): array =>
                $source instanceof JumpSourceInterface ? $source->findById($id) : $source->resolve([$id]));
        }

        if (strlen($query) > self::MAX_NUMBER_LENGTH || preg_match('/\s/u', $query)) {
            return [];
        }

        $hits = [];
        foreach ($this->aliases() as $alias) {
            $hits = [...$hits, ...$this->hits($alias, static fn (SelectionSourceInterface $source): array =>
                $source instanceof JumpSourceInterface ? $source->findByNumber($query) : [])];
        }

        return array_slice($hits, 0, self::MAX_HITS);
    }

    /**
     * The source alias and entity id a pasted admin URL points at, or null when it maps to none.
     *
     * The admin front name is not assumed: a URL copied from another install, or from production
     * into staging, has its own, so the route is looked for right at the start of the path and
     * one segment in.
     *
     * @param string $url
     * @return array{source: string, id: int}|null
     */
    public function parseUrl(string $url): ?array
    {
        if (!str_contains($url, '/')) {
            return null;
        }

        [$path, $queryString] = array_pad(explode('?', explode('#', $url, 2)[0], 2), 2, '');
        $path = (string) preg_replace('#^[a-z][a-z0-9+.-]*://[^/]*#i', '', $path);
        $path = (string) preg_replace(self::KEY_SEGMENT, '', $path);
        $segments = array_values(array_filter(
            explode('/', strtolower($path)),
            static fn (string $s): bool => $s !== ''
        ));
        if (($segments[0] ?? '') === 'index.php') {
            array_shift($segments);
        }

        $query = [];
        foreach (explode('&', $queryString) as $pair) {
            [$name, $value] = array_pad(explode('=', $pair, 2), 2, '');
            if ($name !== '') {
                $query[strtolower(urldecode($name))] = urldecode($value);
            }
        }

        foreach ([0, 1] as $offset) {
            $route = implode('/', array_slice($segments, $offset, 3));
            $params = $this->pairs(array_slice($segments, $offset + 3)) + $query;

            foreach ($this->routes as $map) {
                $param = (string) ($map['param'] ?? '');
                if (strtolower((string) ($map['path'] ?? '')) !== $route || !isset($params[$param])) {
                    continue;
                }

                $id = $params[$param];

                return ctype_digit($id) && (int) $id > 0
                    ? ['source' => (string) ($map['source'] ?? ''), 'id' => (int) $id]
                    : null;
            }
        }

        return null;
    }

    /**
     * @param string $alias
     * @param callable(SelectionSourceInterface): array<int, array<string, mixed>> $lookup
     * @return array<int, array{source: string, item: array<string, mixed>}>
     */
    private function hits(string $alias, callable $lookup): array
    {
        if (!$this->registry->has($alias)) {
            return [];
        }

        $source = $this->registry->get($alias);
        if (!$this->authorization->isAllowed($source->getAclResource())) {
            return [];
        }

        $hits = [];
        foreach ($lookup($source) as $row) {
            // A row without a destination is a picker row, and the jump has nowhere to go with it.
            if (is_array($row) && !empty($row['url'])) {
                $hits[] = ['source' => $alias, 'item' => $row];
            }
        }

        return $hits;
    }

    /**
     * Mapped source aliases, once each, in declaration order.
     *
     * @return array<int, string>
     */
    private function aliases(): array
    {
        return array_values(array_unique(array_map(
            static fn (array $map): string => (string) ($map['source'] ?? ''),
            array_values($this->routes)
        )));
    }

    /**
     * Magento's path parameters, `name/value/name/value`, as a map.
     *
     * @param array<int, string> $segments
     * @return array<string, string>
     */
    private function pairs(array $segments): array
    {
        $params = [];
        for ($i = 0; $i + 1 < count($segments); $i += 2) {
            $params[$segments[$i]] = $segments[$i + 1];
        }

        return $params;
    }
}
