<?php

declare(strict_types=1);

namespace Nebula\Component\Test\Unit\Model\Selection;

use Magento\Framework\AuthorizationInterface;
use Nebula\Component\Api\V1\JumpSourceInterface;
use Nebula\Component\Api\V1\SelectionSourceInterface;
use Nebula\Component\Model\Selection\JumpResolver;
use Nebula\Component\Model\Selection\SelectionSourceRegistry;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The Cmd-K jump: which pasted URL names which record, and that a hit the role may not open is
 * never returned (nor its source queried).
 */
final class JumpResolverTest extends TestCase
{
    private const ROUTES = [
        'sales_order_view' => ['path' => 'sales/order/view', 'param' => 'order_id', 'source' => 'sales_order'],
        'catalog_product_edit' => ['path' => 'catalog/product/edit', 'param' => 'id', 'source' => 'catalog_product'],
        'admin_order_shipment_view' => [
            'path' => 'admin/order_shipment/view',
            'param' => 'shipment_id',
            'source' => 'sales_shipment',
        ],
        'customer_edit' => ['path' => 'customer/index/edit', 'param' => 'id', 'source' => 'customer'],
    ];

    /** @var array<string, array<int, string>> calls made per source alias */
    private array $calls = [];

    /**
     * @return array<string, array{0: string, 1: array{source: string, id: int}|null}>
     */
    public static function urls(): array
    {
        return [
            'a session key' => [
                'https://shop.test/admin/sales/order/view/order_id/12/key/9f86d081884c7d659a2feaa0c55ad015/',
                ['source' => 'sales_order', 'id' => 12],
            ],
            // The menu ships this form; its slashes would otherwise read as path parameters.
            'the cached placeholder key' => [
                'https://shop.test/admin/sales/order/view/key/$sales/order/view$/order_id/12/',
                ['source' => 'sales_order', 'id' => 12],
            ],
            'the key before the id' => [
                '/admin/catalog/product/edit/key/abc123/id/5/',
                ['source' => 'catalog_product', 'id' => 5],
            ],
            'another admin front name' => [
                'https://prod.test/backoffice/catalog/product/edit/id/5/',
                ['source' => 'catalog_product', 'id' => 5],
            ],
            'index.php in the path' => [
                'https://shop.test/index.php/admin/customer/index/edit/id/7/',
                ['source' => 'customer', 'id' => 7],
            ],
            'an adminhtml route' => [
                'https://shop.test/admin/admin/order_shipment/view/shipment_id/3/key/x/',
                ['source' => 'sales_shipment', 'id' => 3],
            ],
            'a query string id' => [
                'https://shop.test/admin/customer/index/edit/?id=7',
                ['source' => 'customer', 'id' => 7],
            ],
            'no key at all' => ['sales/order/view/order_id/12', ['source' => 'sales_order', 'id' => 12]],
            'an unmapped route' => ['https://shop.test/admin/sales/order/index/key/abc/', null],
            'a non numeric id' => ['https://shop.test/admin/sales/order/view/order_id/abc/', null],
            'a zero id' => ['https://shop.test/admin/sales/order/view/order_id/0/', null],
            'not a url' => ['000000012', null],
        ];
    }

    /**
     * @param string $url
     * @param array{source: string, id: int}|null $expected
     * @return void
     */
    #[DataProvider('urls')]
    public function testAPastedUrlNamesItsRecord(string $url, ?array $expected): void
    {
        self::assertSame($expected, $this->resolver([])->parseUrl($url));
    }

    public function testAUrlHitComesFromTheSourceWithItsOwnUrl(): void
    {
        $hits = $this->resolver(['Magento_Sales::actions_view'])
            ->resolve('https://other.test/admin/sales/order/view/order_id/12/key/stale/');

        self::assertSame([['source' => 'sales_order', 'item' => [
            'id' => 12,
            'label' => '#12',
            'url' => '/admin/sales/order/view/order_id/12/key/fresh/',
        ]]], $hits);
        self::assertSame(['id:12'], $this->calls['sales_order']);
    }

    public function testASourceWhoseResolveTakesAnotherValueIsAskedById(): void
    {
        $this->resolver(['Magento_Catalog::products'])->resolve('/admin/catalog/product/edit/id/5/');

        self::assertSame(['id:5'], $this->calls['catalog_product']);
    }

    public function testAUrlHitTheRoleMayNotOpenIsNotReturnedNorLookedUp(): void
    {
        $hits = $this->resolver([])->resolve('/admin/sales/order/view/order_id/12/');

        self::assertSame([], $hits);
        self::assertArrayNotHasKey('sales_order', $this->calls);
    }

    public function testANumberIsTriedOnlyAgainstPermittedSourcesThatSupportIt(): void
    {
        $hits = $this->resolver(['Magento_Catalog::products', 'Magento_Customer::manage'])->resolve('24-MB01');

        self::assertSame(['catalog_product'], array_column($hits, 'source'));
        self::assertSame(['number:24-MB01'], $this->calls['catalog_product']);
        self::assertArrayNotHasKey('sales_order', $this->calls, 'Orders were queried for a role without them.');
        self::assertArrayNotHasKey('customer', $this->calls, 'A source without exact lookups was queried.');
    }

    public function testAnIncrementIdIsAnExactMatchOnTheOrder(): void
    {
        $hits = $this->resolver(['Magento_Sales::actions_view'])->resolve(' 000000012 ');

        self::assertSame(['sales_order'], array_column($hits, 'source'));
        self::assertSame(['number:000000012'], $this->calls['sales_order']);
    }

    public function testATermWithASpaceIsNoNumber(): void
    {
        self::assertSame([], $this->resolver(['Magento_Sales::actions_view'])->resolve('jane doe'));
        self::assertSame([], $this->calls);
    }

    public function testASourceWithoutExactLookupsIsAskedThroughResolveAndARowWithoutAUrlIsDropped(): void
    {
        self::assertSame([], $this->resolver(['Magento_Customer::manage'])->resolve('/admin/customer/index/edit/id/7/'));
        self::assertSame(['resolve:7'], $this->calls['customer']);
    }

    /**
     * @param array<int, string> $allowed
     * @return JumpResolver
     */
    private function resolver(array $allowed): JumpResolver
    {
        $authorization = $this->createStub(AuthorizationInterface::class);
        $authorization->method('isAllowed')->willReturnCallback(
            static fn (string $resource): bool => in_array($resource, $allowed, true)
        );

        $registry = new SelectionSourceRegistry([
            'sales_order' => $this->jumpSource('sales_order', 'Magento_Sales::actions_view'),
            'catalog_product' => $this->jumpSource('catalog_product', 'Magento_Catalog::products'),
            'customer' => $this->plainSource('customer', 'Magento_Customer::manage'),
        ]);

        return new JumpResolver($registry, $authorization, self::ROUTES);
    }

    /**
     * A source with exact lookups whose resolve() takes the entity id.
     *
     * @param string $alias
     * @param string $resource
     * @return SelectionSourceInterface
     */
    private function jumpSource(string $alias, string $resource): SelectionSourceInterface
    {
        $log = function (string $call) use ($alias): void {
            $this->calls[$alias][] = $call;
        };
        $row = static fn (int $id): array => [
            'id' => $id,
            'label' => '#' . $id,
            'url' => '/admin/sales/order/view/order_id/' . $id . '/key/fresh/',
        ];

        return new class ($resource, $log, $row) implements SelectionSourceInterface, JumpSourceInterface {
            /**
             * @param string $resource
             * @param \Closure $log
             * @param \Closure $row
             */
            public function __construct(
                private readonly string $resource,
                private readonly \Closure $log,
                private readonly \Closure $row
            ) {
            }

            public function search(string $query, int $page, int $pageSize, array $exclude): array
            {
                return [];
            }

            public function resolve(array $values): array
            {
                ($this->log)('resolve:' . implode(',', $values));

                return array_map(fn ($v): array => ($this->row)((int) $v), $values);
            }

            public function getAclResource(): string
            {
                return $this->resource;
            }

            public function findById(int $id): array
            {
                ($this->log)('id:' . $id);

                return [($this->row)($id)];
            }

            public function findByNumber(string $term): array
            {
                ($this->log)('number:' . $term);

                return [($this->row)(12)];
            }
        };
    }

    /**
     * A picker only source: resolve() answers, but its rows carry no url.
     *
     * @param string $alias
     * @param string $resource
     * @return SelectionSourceInterface
     */
    private function plainSource(string $alias, string $resource): SelectionSourceInterface
    {
        $log = function (string $call) use ($alias): void {
            $this->calls[$alias][] = $call;
        };

        return new class ($resource, $log) implements SelectionSourceInterface {
            /**
             * @param string $resource
             * @param \Closure $log
             */
            public function __construct(private readonly string $resource, private readonly \Closure $log)
            {
            }

            public function search(string $query, int $page, int $pageSize, array $exclude): array
            {
                ($this->log)('search:' . $query);

                return [];
            }

            public function resolve(array $values): array
            {
                ($this->log)('resolve:' . implode(',', $values));

                return array_map(static fn ($v): array => ['id' => (int) $v, 'label' => 'Jane'], $values);
            }

            public function getAclResource(): string
            {
                return $this->resource;
            }
        };
    }
}
