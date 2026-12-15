<?php

declare(strict_types=1);

namespace Nebula\Grid\Model\DataProvider;

use Magento\Framework\App\RequestInterface;
use Magento\Framework\Data\Collection;
use Magento\Framework\Data\Collection\AbstractDb as DbCollection;
use Magento\Framework\ObjectManagerInterface;
use Magento\Framework\Stdlib\DateTime\TimezoneInterface;
use Psr\Log\LoggerInterface;
use Nebula\Component\Api\V1\GridDataProviderInterface;
use Nebula\Component\Exception\UnknownAliasException;
use Nebula\Grid\Api\V1\CollectionRegistryInterface;

/**
 * Generic grid data provider backed by a Magento resource collection.
 *
 * Resolves a DI-declared collection alias to an FQCN, applies whitelisted
 * filters/sort/pagination from the request, and returns the grid payload.
 *
 * Accepts any {@see Collection} — the shared base of the plain DB collections
 * (`Model\ResourceModel\Db\Collection\AbstractCollection`), EAV collections
 * (`Eav\Model\Entity\Collection\AbstractCollection`, e.g. catalog product /
 * review product), AND in-memory list collections that extend
 * `Data\Collection` directly (e.g. the Cache Management / Index Management
 * grids, populated from a service list rather than a DB query). The base
 * declares every method used here (addFieldToFilter/setOrder/setPageSize/
 * setCurPage/getSize/getItems), applied in-memory for list collections.
 */
class CollectionProvider implements GridDataProviderInterface
{
    /**
     * Upper bound for request-controlled page size; prevents memory-exhaustion
     * via an arbitrarily large ?pageSize value.
     *
     * @var int
     */
    private const MAX_PAGE_SIZE = 200;

    /**
     * Page size used when the request supplies none, or a non-positive one. A
     * non-positive value must never mean "unbounded" — that loads the entire
     * collection into memory (DoS/OOM).
     *
     * @var int
     */
    private const DEFAULT_PAGE_SIZE = 20;

    /**
     * Ceiling for CSV/XML export fetches. Far above the interactive cap so an
     * export returns the whole grid rather than a single page, but still bounded
     * so a pathological table cannot exhaust admin memory. Larger result sets
     * should ride Magento's async-operations queue.
     *
     * @var int
     */
    private const MAX_EXPORT_PAGE_SIZE = 100000;

    /**
     * ObjectManager::create() is used to instantiate per-call collections
     * because collections carry stateful filter/page cursors and must not be
     * shared. The class name is NOT taken from JSON: it comes from
     * $collectionRegistry->resolve($alias), where the alias was declared in DI
     * (etc/di.xml) at compile time.
     *
     * @param \Magento\Framework\ObjectManagerInterface $objectManager
     * @param \Psr\Log\LoggerInterface $logger
     * @param \Nebula\Grid\Api\V1\CollectionRegistryInterface $collectionRegistry
     * @param \Magento\Framework\App\RequestInterface $request
     * @param \Magento\Framework\Stdlib\DateTime\TimezoneInterface $timezone
     */
    public function __construct(
        private readonly ObjectManagerInterface $objectManager,
        private readonly LoggerInterface $logger,
        private readonly CollectionRegistryInterface $collectionRegistry,
        private readonly RequestInterface $request,
        // Protected, not private: a subclass that has to take a date filter out
        // of the generic path and apply it itself still needs the store's
        // timezone to compute the same day boundaries. Injecting a second
        // TimezoneInterface beside this one would be two sources for one answer.
        protected readonly TimezoneInterface $timezone
    ) {
    }

    /**
     * Fetch the grid rows and total count for the given definition and request.
     *
     * @param array<string, mixed> $config
     * @param array<string, mixed> $params
     * @return array{items: array<int, array<string, mixed>>, totalCount: int}
     */
    public function getData(array $config, array $params = []): array
    {
        $alias = (string) ($config['collection'] ?? '');
        if ($alias === '') {
            return ['items' => [], 'totalCount' => 0];
        }

        try {
            $collectionClass = $this->collectionRegistry->resolve($alias);
        } catch (UnknownAliasException $e) {
            $this->logger->warning(
                'NebulaGrid: unknown collection alias',
                ['alias' => $alias, 'message' => $e->getMessage()]
            );
            return ['items' => [], 'totalCount' => 0];
        }

        $collection = $this->objectManager->create($collectionClass);

        if (!$collection instanceof Collection) {
            $this->logger->warning(
                'NebulaGrid: collection alias resolves to non-collection class',
                ['alias' => $alias, 'class' => $collectionClass]
            );
            return ['items' => [], 'totalCount' => 0];
        }

        // A grid that belongs to one record rather than to a whole table:
        // `scope` binds a collection field to a request param, which is what
        // "reviews for THIS product" needs and what previously forced a
        // bespoke provider per page. Declared in the definition, never taken
        // from the request, so it cannot be widened by a query string.
        $scoped = $this->applyScope($collection, $config);
        if ($scoped === null) {
            return ['items' => [], 'totalCount' => 0];
        }

        // Collection-preparation seam (F4): joins, store scope, group(), arg'd
        // init. The base applies the optional `method` config; subclasses
        // override to add what generic field filter/sort/search cannot express.
        $collection = $this->prepareCollection($collection, $config, $params);

        $columns = $config['columns'] ?? [];
        $filters = $params['filters'] ?? [];
        $processedRanges = [];

        foreach ($filters as $field => $value) {
            if ($value === '' || $value === null) {
                continue;
            }

            // Range filters: field_from / field_to
            $baseField = preg_replace('/_(from|to)$/', '', $field);
            if ($baseField !== $field && isset($columns[$baseField])) {
                if (in_array($baseField, $processedRanges, true)) {
                    continue;
                }
                $processedRanges[] = $baseField;
                $condition = [];
                $from = $filters[$baseField . '_from'] ?? '';
                $to = $filters[$baseField . '_to'] ?? '';
                if ($from !== '' && $from !== null) {
                    $condition['from'] = $from;
                }
                if ($to !== '' && $to !== null) {
                    $condition['to'] = $to;
                }
                if (!empty($condition)) {
                    $filterType = $columns[$baseField]['filter'] ?? 'text';
                    if ($filterType === 'date') {
                        // The admin types a date in the store's timezone and the
                        // column now displays in it, so the bounds have to be
                        // moved to UTC to match what is stored — otherwise a row
                        // shown as the 24th is missed by a filter for the 24th.
                        // Magento does not do this: `date => true` only reformats.
                        $localised = ($columns[$baseField]['timezone'] ?? true) !== false;
                        if (isset($condition['from'])) {
                            $condition['from'] = $this->dayBoundary($condition['from'], '00:00:00', $localised);
                        }
                        if (isset($condition['to'])) {
                            $condition['to'] = $this->dayBoundary($condition['to'], '23:59:59', $localised);
                        }
                        $condition['date'] = true;
                    }
                    // Resolve the DB expression only after confirming the key is
                    // declared (guard above), so a request can never filter on
                    // an arbitrary column.
                    $collection->addFieldToFilter(
                        $this->resolveFilterIndex($columns[$baseField], $baseField),
                        $condition
                    );
                }
                continue;
            }

            // Ignore any filter on a column not declared in the grid definition:
            // a request must not be able to filter on arbitrary DB columns.
            if (!isset($columns[$field])) {
                continue;
            }

            // Select filter: exact match. Resolve the DB expression only after
            // confirming the key is declared.
            $filterType = $columns[$field]['filter'] ?? 'text';
            $target = $this->resolveFilterIndex($columns[$field], $field);
            if ($filterType === 'select') {
                // `['eq' => v]` rather than a bare `v` on a DB collection.
                // The two are equivalent to AbstractDb, but a collection that
                // *rewrites* a filter has to recognise the shape first, and
                // core writes those against the array form: Now Online's
                // collection turns a `visitor_type` filter into a `customer_id`
                // one only `if (is_array($condition) && isset($condition['eq']))`,
                // so a bare value fell through as `customer_id = 'c'` and matched
                // nothing. In-memory collections keep the scalar — their
                // addFieldToFilter compares the value directly and would never
                // match an array.
                $collection->addFieldToFilter(
                    $target,
                    $collection instanceof DbCollection ? ['eq' => $value] : $value
                );
            } else {
                $collection->addFieldToFilter($target, ['like' => '%' . $value . '%']);
            }
        }

        $search = $params['search'] ?? '';
        if (!empty($search)) {
            $searchFields = [];
            foreach ($config['columns'] ?? [] as $key => $col) {
                if (!empty($col['searchable'])) {
                    // Each searchable column is declared, so resolving its DB
                    // expression here cannot introduce an arbitrary column.
                    $searchFields[] = $this->resolveFilterIndex($col, (string) $key);
                }
            }
            if (!empty($searchFields)) {
                $conditions = array_fill(0, count($searchFields), ['like' => '%' . $search . '%']);
                $collection->addFieldToFilter($searchFields, $conditions);
            }
        }

        // Only sort by a column the grid actually declares — never by an
        // arbitrary request-supplied identifier.
        $sort = $params['sort'] ?? '';
        $sortDir = $params['sortDir'] ?? 'asc';
        if ($sort !== '' && isset($columns[$sort])) {
            // Resolve the DB expression only after confirming the key is
            // declared, so a request can never sort by an arbitrary column.
            $collection->setOrder(
                $this->resolveSortIndex($columns[$sort], $sort),
                strtoupper($sortDir) === 'DESC' ? 'DESC' : 'ASC'
            );
        }

        $page = max(1, (int) ($params['page'] ?? 1));

        // Always set a bounded page size. A missing or non-positive ?pageSize must
        // fall back to a default, never skip the limit (which would load the whole
        // collection — DoS/OOM). Export mode raises the ceiling so a CSV/XML export
        // returns the full grid instead of one interactive page.
        $isExport = !empty($params['export']);
        $ceiling = $isExport ? self::MAX_EXPORT_PAGE_SIZE : self::MAX_PAGE_SIZE;
        $fallback = $isExport ? self::MAX_EXPORT_PAGE_SIZE : self::DEFAULT_PAGE_SIZE;
        $pageSize = (int) ($params['pageSize'] ?? $fallback);
        if ($pageSize < 1) {
            $pageSize = $fallback;
        }
        $pageSize = min($pageSize, $ceiling);
        $collection->setPageSize($pageSize);
        $collection->setCurPage($page);

        // Some real Magento collections add filters in _initSelect() without
        // qualifying with `main_table.`, then later self-join (e.g. theme grid),
        // producing ambiguous-column SQL errors. Best-effort: log the error and
        // flag the result so the grid shows an error state instead of breaking
        // the page or passing a failure off as "no records".
        //
        // Build rows from getItems() rather than toArray(): the EAV collection
        // (Eav\...\AbstractCollection, used by catalog product and review
        // grids) overrides toArray() to return rows keyed by entity id with no
        // `items` wrapper, so `toArray()['items']` is always empty for them.
        // getItems()->getData() yields the row map uniformly for Db and EAV.
        try {
            $items = [];
            foreach ($collection->getItems() as $row) {
                $items[] = $row->getData();
            }

            return [
                'items' => $items,
                'totalCount' => $collection->getSize(),
            ];
        } catch (\Throwable $e) {
            $this->logger->error(sprintf(
                'Nebula CollectionProvider failed to fetch %s: %s',
                $collectionClass,
                $e->getMessage()
            ));
            return [
                'items' => [],
                'totalCount' => 0,
                'error' => true,
            ];
        }
    }

    /**
     * One end of a date filter, as the DB stores it.
     *
     * `$date` is a calendar day the admin picked; `$time` pins it to the start
     * or end of that day. When the column is an instant, the day is read in the
     * store's timezone and handed back in UTC, so the bound lines up with the
     * stored value and with what the column displays. A column that opted out of
     * timezone handling (a plain `date` column, a coupon expiry) is left alone —
     * shifting it would push the bound off the day the admin picked.
     */
    private function dayBoundary(mixed $date, string $time, bool $localised): string
    {
        // Cast rather than type-hint: the value comes from the query string, so
        // it can be an array or a bool, and a filter the admin cannot even type
        // must not be able to take the page down with a TypeError.
        $value = (is_scalar($date) ? (string) $date : '') . ' ' . $time;

        if (!$localised) {
            return $value;
        }

        try {
            return (new \DateTimeImmutable($value, new \DateTimeZone($this->timezone->getConfigTimezone())))
                ->setTimezone(new \DateTimeZone('UTC'))
                ->format('Y-m-d H:i:s');
        } catch (\Exception) {
            // An unparseable date is left as it was; the filter then matches
            // nothing rather than throwing the whole grid away.
            return $value;
        }
    }

    /**
     * Collection-preparation seam.
     *
     * The generic provider handles field filter/sort/search/pagination, but
     * many legacy grids need collection preparation it cannot express: joins,
     * store scope, `group()`, or an arg'd init method (e.g.
     * `Review\Product\Collection::addStoreFilter()` joins `review_store` and
     * groups). Subclasses register under their own DataProviderRegistry alias
     * and override this hook to add that preparation, then delegate to
     * `parent::prepareCollection()` to retain the optional `method` config.
     *
     * Runs once after instantiation and before any request-driven
     * filter/sort/pagination (which honor the F3 column index resolution), so
     * a subclass never has to reimplement that logic.
     *
     * The base honors `$config['method']`: an argument-less collection method
     * invoked after creation. `$params` (the grid request: filters, sort,
     * page, search) is passed so subclasses can scope on request state; the
     * base ignores it.
     *
     * @param Collection $collection
     * @param array<string, mixed> $config
     * @param array<string, mixed> $params
     * @return Collection
     */
    /**
     * Apply the definition's `scope`, if it declares one.
     *
     * Returns null when the grid is scoped but the request carries no id — an
     * empty grid, not every row in the table. Getting that backwards would turn
     * "reviews for product 42" into "every review in the store" whenever the id
     * went missing, which is the wrong failure direction for a page that is
     * always reached with one.
     *
     * `method` instead of `field` hands the id to a collection method, for collections that
     * scope by a join rather than a column (`addCustomerFilter`, `addCustomerIdFilter`). A
     * method the collection lacks also answers empty, and is logged.
     *
     * @param array<string, mixed> $config
     */
    private function applyScope(Collection $collection, array $config): ?Collection
    {
        $scope = $config['scope'] ?? null;
        $field = is_array($scope) ? (string) ($scope['field'] ?? '') : '';
        $method = is_array($scope) ? (string) ($scope['method'] ?? '') : '';

        if (!is_array($scope) || empty($scope['param']) || ($field === '' && $method === '')) {
            return $collection;
        }

        $value = $this->request->getParam((string) $scope['param']);

        if ($value === null || $value === '') {
            return null;
        }

        // Core's method filters cast the value and MySQL compares '62abc' as 62, so an id that is not
        // all digits would scope to another record rather than to none.
        $numeric = $method !== '' || !empty($scope['numeric']);
        if ($numeric && (!is_string($value) || !ctype_digit($value))) {
            return null;
        }

        if ($method !== '') {
            if (!is_callable([$collection, $method])) {
                $this->logger->warning(
                    'NebulaGrid: scope method not found on collection',
                    ['method' => $method, 'class' => $collection::class]
                );
                return null;
            }
            $collection->{$method}($value);

            return $collection;
        }

        $collection->addFieldToFilter($field, ['eq' => $value]);

        return $collection;
    }

    protected function prepareCollection(
        Collection $collection,
        array $config,
        array $params
    ): Collection {
        $method = $config['method'] ?? '';
        if (!empty($method) && method_exists($collection, $method)) {
            $collection->$method();
        }

        return $collection;
    }

    /**
     * Resolve the DB expression a declared column filters/searches on.
     *
     * Legacy grids often declare a JSON column key that differs from the DB
     * field, e.g. key `status` backed by `filter_index => 'rt.status_id'`.
     * Preference order: `filter_index` (fully-qualified filter expression),
     * then `index` (DB field), then the column key itself.
     *
     * MUST be called only after the key is confirmed declared — this method
     * trusts the definition, not the request.
     *
     * @param array<string, mixed> $column
     * @param string $key
     * @return string
     */
    private function resolveFilterIndex(array $column, string $key): string
    {
        return (string) ($column['filter_index'] ?? $column['index'] ?? $key);
    }

    /**
     * Resolve the DB expression a declared column sorts on.
     *
     * Preference order: `sortIndex`, then `index`, then the column key itself.
     *
     * MUST be called only after the key is confirmed declared — this method
     * trusts the definition, not the request.
     *
     * @param array<string, mixed> $column
     * @param string $key
     * @return string
     */
    private function resolveSortIndex(array $column, string $key): string
    {
        return (string) ($column['sortIndex'] ?? $column['index'] ?? $key);
    }
}
