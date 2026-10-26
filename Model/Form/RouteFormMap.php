<?php

declare(strict_types=1);

namespace Nebula\Form\Model\Form;

use Magento\Framework\Filesystem\Driver\File as FileDriver;
use Magento\Framework\Module\Dir\Reader as DirReader;
use Magento\Framework\Module\ModuleListInterface;
use Psr\Log\LoggerInterface;
use Nebula\Component\Api\V1\DefinitionResolverInterface;

/**
 * Builds a reverse lookup of admin full-action-name => { form_id, replaces }
 * from the compiled Nebula form definitions.
 *
 * Form JSON definitions self-describe their wiring via two top-level keys:
 *  - `route`    — string OR array of strings: the admin full-action-name(s) the
 *                 form mounts on (e.g. "cms_block_edit").
 *  - `replaces` — optional legacy Magento block name(s) to remove — string OR
 *                 array of strings (e.g. "cms_block_form", or
 *                 ["adminhtml.user.edit.tabs", "adminhtml.user.edit"]).
 *  - `replacesClass` — optional legacy block *class* name(s), for controllers
 *                 that build the block with `createBlock(Foo::class)` and no
 *                 name. Those get a generated name (`system\design\edit_0`)
 *                 that depends on an increment counter, so there is nothing
 *                 stable to match by name. {@see SuppressReplacedBlock}.
 *  - `routeWhen` — optional guard, for when a route is not an identity. Several
 *                 definitions may declare the same full-action-name as long as
 *                 each narrows it to a different request state; the first whose
 *                 guard holds wins. {@see RouteConditionEvaluator}.
 *
 * Several forms per route, and why. A full action name identifies a page for
 * almost every admin route, and for those the map is a plain lookup. It is not
 * an identity for controllers that forward: `EditWebsite` and `EditGroup` both
 * end up as `adminhtml_system_store_editstore`, so three entity types share one
 * key. Each route therefore holds a *list* of candidates, ordered most-specific
 * first, and {@see find()} returns the first one whose `routeWhen` matches the
 * request. An unguarded definition sorts last and acts as the fallback.
 *
 * Enumeration: there is no resolver API to list every definition, so this class
 * discovers all `view/adminhtml/form/*.json` ids across enabled modules — the
 * same discovery strategy {@see \Nebula\Component\Console\Command\CompileCommand}
 * uses — then resolves each via {@see DefinitionResolverInterface} so the merged
 * (and mode-appropriately cached/compiled) payload is read.
 *
 * The map is memoised per-request: the manifest does not change at runtime, and
 * the underlying resolver already handles cross-request caching (cache type in
 * default mode, compiled manifest in production).
 */
class RouteFormMap
{
    /** @var string */
    private const DEFINITION_TYPE = 'form';

    /**
     * Source name no evaluator recognises, used to park a definition whose
     * `routeWhen` could not be read. {@see normaliseRouteWhen()}.
     *
     * @var string
     */
    private const UNSATISFIABLE_GUARD = '__unreadable';

    /**
     * @var array<string, list<array{
     *     form_id: string,
     *     replaces: array<int, string>,
     *     replaces_class: array<int, class-string>,
     *     route_when: array<string, mixed>
     * }>>|null
     */
    private ?array $map = null;

    public function __construct(
        private readonly DefinitionResolverInterface $definitionResolver,
        private readonly DirReader $dirReader,
        private readonly FileDriver $fileDriver,
        private readonly ModuleListInterface $moduleList,
        private readonly LoggerInterface $logger,
        private readonly RouteConditionEvaluator $conditionEvaluator
    ) {
    }

    /**
     * Resolve a single admin full-action-name to the form mounted on *this*
     * request, or null.
     *
     * @param string $fullActionName
     * @return array{
     *     form_id: string,
     *     replaces: array<int, string>,
     *     replaces_class: array<int, class-string>
     * }|null
     */
    public function find(string $fullActionName): ?array
    {
        // Matched case-insensitively. `getFullActionName()` returns the action
        // as the route declared it, so a camelCase action stays camelCase
        // (`tax_rate_importExport`), while the layout handle every definition is
        // written against is lowercased. A definition that matched the handle
        // would silently fail to match the request — which is how the tax rate
        // import/export page rendered its Nebula form and core's blocks at once.
        foreach ($this->getMap()[strtolower($fullActionName)] ?? [] as $candidate) {
            if ($this->conditionEvaluator->matches($candidate['route_when'])) {
                return [
                    'form_id' => $candidate['form_id'],
                    'replaces' => $candidate['replaces'],
                    'replaces_class' => $candidate['replaces_class'],
                ];
            }
        }

        return null;
    }

    /**
     * The whole reverse lookup table: route => candidates, most specific first.
     *
     * @return array<string, list<array{
     *     form_id: string,
     *     replaces: array<int, string>,
     *     replaces_class: array<int, class-string>,
     *     route_when: array<string, mixed>
     * }>>
     */
    public function getMap(): array
    {
        if ($this->map !== null) {
            return $this->map;
        }

        $map = [];

        foreach ($this->discoverFormIds() as $formId) {
            try {
                $definition = $this->definitionResolver->resolve(self::DEFINITION_TYPE, $formId);
            } catch (\Throwable $e) {
                $this->logger->warning('Nebula RouteFormMap: failed to resolve form definition.', [
                    'form_id' => $formId,
                    'exception' => $e->getMessage(),
                ]);
                continue;
            }

            $routes = $this->normaliseRoutes($definition['route'] ?? null);
            if ($routes === []) {
                continue;
            }

            $replaces = $this->normaliseReplaces($definition['replaces'] ?? null);
            $replacesClass = $this->normaliseReplaces($definition['replacesClass'] ?? null);
            $routeWhen = $this->normaliseRouteWhen($definition['routeWhen'] ?? null, $formId);

            foreach ($routes as $route) {
                $conflict = $this->findConflict($map[$route] ?? [], $routeWhen);
                if ($conflict !== null) {
                    // Two definitions that narrow the route the same way — or
                    // two that do not narrow it at all — are a genuine clash:
                    // whichever discovery happened to reach first would win,
                    // silently. Distinct guards are not a clash, they are the
                    // point.
                    $this->logger->warning('Nebula RouteFormMap: route claimed by multiple forms.', [
                        'route' => $route,
                        'existing_form_id' => $conflict,
                        'conflicting_form_id' => $formId,
                    ]);
                    continue;
                }

                $map[$route][] = [
                    'form_id' => $formId,
                    'replaces' => $replaces,
                    'replaces_class' => $replacesClass,
                    'route_when' => $routeWhen,
                ];
            }
        }

        foreach ($map as $route => $candidates) {
            $map[$route] = $this->orderBySpecificity($candidates);
        }

        return $this->map = $map;
    }

    /**
     * The form id already claiming this route with the same guard, or null.
     *
     * @param list<array{form_id: string, route_when: array<string, mixed>}> $candidates
     * @param array<string, mixed> $routeWhen
     */
    private function findConflict(array $candidates, array $routeWhen): ?string
    {
        foreach ($candidates as $candidate) {
            if ($candidate['route_when'] == $routeWhen) {
                return $candidate['form_id'];
            }
        }

        return null;
    }

    /**
     * Most specific first, so a guarded definition is consulted before an
     * unguarded one and an unguarded one behaves as the route's fallback.
     * Specificity is the number of expectations a guard makes; ties break on
     * form id so the order does not depend on module discovery order, which is
     * effectively arbitrary and would make the winner vary between installs.
     *
     * @param list<array{form_id: string, route_when: array<string, mixed>}> $candidates
     * @return list<array{form_id: string, route_when: array<string, mixed>}>
     */
    private function orderBySpecificity(array $candidates): array
    {
        usort($candidates, function (array $a, array $b): int {
            return ($this->specificity($b['route_when']) <=> $this->specificity($a['route_when']))
                ?: strcmp($a['form_id'], $b['form_id']);
        });

        return $candidates;
    }

    /**
     * @param array<string, mixed> $routeWhen
     */
    private function specificity(array $routeWhen): int
    {
        $count = 0;
        foreach ($routeWhen as $expectations) {
            $count += is_array($expectations) ? count($expectations) : 1;
        }

        return $count;
    }

    /**
     * Normalise the `routeWhen` key into `source => [key => expectation]`, and
     * sort it so two definitions declaring the same guard in a different key
     * order still register as the same guard.
     *
     * A malformed guard is *not* dropped. Dropping it would turn a definition
     * that meant to narrow a route into one that claims it outright, which is
     * the failure this whole mechanism exists to avoid; instead it is replaced
     * with a guard {@see RouteConditionEvaluator} can never satisfy, so the
     * definition mounts nowhere and the legacy page renders alone.
     *
     * @param mixed $routeWhen
     * @param string $formId
     * @return array<string, mixed>
     */
    private function normaliseRouteWhen(mixed $routeWhen, string $formId): array
    {
        if ($routeWhen === null) {
            return [];
        }

        if (!is_array($routeWhen)) {
            $this->logger->warning('Nebula RouteFormMap: routeWhen is not an object; the form will not mount.', [
                'form_id' => $formId,
            ]);

            return [self::UNSATISFIABLE_GUARD => []];
        }

        ksort($routeWhen);

        return $routeWhen;
    }

    /**
     * Discover every `form` definition id by scanning view/adminhtml/form/*.json
     * across all enabled modules. Mirrors CompileCommand::discoverPairs().
     *
     * @return array<int, string>
     */
    private function discoverFormIds(): array
    {
        $ids = [];

        foreach ($this->moduleList->getNames() as $moduleName) {
            try {
                $moduleDir = $this->dirReader->getModuleDir('', $moduleName);
            } catch (\Throwable) {
                continue;
            }

            $dir = $moduleDir . '/view/adminhtml/' . self::DEFINITION_TYPE;

            try {
                if (!$this->fileDriver->isExists($dir)) {
                    continue;
                }
                $entries = $this->fileDriver->readDirectory($dir);
            } catch (\Throwable) {
                continue;
            }

            foreach ($entries as $entry) {
                if (!str_ends_with($entry, '.json')) {
                    continue;
                }
                // Two modules may expose the same id — dedupe; the resolver merges them.
                $id = basename($entry, '.json');
                $ids[$id] = $id;
            }
        }

        return array_values($ids);
    }

    /**
     * Normalise the `route` key (string or array of strings) into a list of
     * non-empty full-action-name strings.
     *
     * @param mixed $route
     * @return array<int, string>
     */
    private function normaliseRoutes(mixed $route): array
    {
        if (is_string($route)) {
            $route = [$route];
        }

        if (!is_array($route)) {
            return [];
        }

        $routes = [];
        foreach ($route as $value) {
            if (is_string($value) && $value !== '') {
                // Lowercased on the way in so the map is keyed the way
                // {@see find()} looks it up, and so two definitions cannot
                // claim the same route in different casings without colliding.
                $value = strtolower($value);
                // Key by the route string so a value repeated across the array
                // collapses to a single entry; array_values() re-indexes below.
                $routes[$value] = $value;
            }
        }

        return array_values($routes);
    }

    /**
     * Normalise a `replaces` / `replacesClass` key (string, array of strings, or
     * absent) into a list of non-empty strings. Mirrors {@see normaliseRoutes()}.
     *
     * @param mixed $replaces
     * @return array<int, string>
     */
    private function normaliseReplaces(mixed $replaces): array
    {
        if (is_string($replaces)) {
            $replaces = [$replaces];
        }

        if (!is_array($replaces)) {
            return [];
        }

        $blocks = [];
        foreach ($replaces as $value) {
            if (is_string($value) && $value !== '') {
                // Key by the block name to dedupe repeated entries.
                $blocks[$value] = $value;
            }
        }

        return array_values($blocks);
    }
}
