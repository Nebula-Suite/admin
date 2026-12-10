<?php

declare(strict_types=1);

namespace Nebula\Grid\Test\Unit\Model;

use Magento\Framework\App\RequestInterface;
use Magento\Framework\Event\ManagerInterface as EventManagerInterface;
use PHPUnit\Framework\TestCase;
use Nebula\Component\Model\DataProviderResolver;
use Nebula\Grid\Model\GridDataLoader;

class GridDataLoaderTest extends TestCase
{
    public function testReturnsEmptyShapeWhenNoProviderConfigured(): void
    {
        $resolver = $this->createMock(DataProviderResolver::class);
        $resolver->expects($this->never())->method('fetch');

        $loader = $this->makeLoader($resolver);
        $result = $loader->load([], $this->createStub(RequestInterface::class), 1, 20, '', 'asc', []);

        $this->assertSame(['items' => [], 'totalCount' => 0], $result);
    }

    public function testForwardsRequestParamsToProviderAlias(): void
    {
        $request = $this->createStub(RequestInterface::class);
        $request->method('getParam')->willReturnCallback(
            static fn (string $key, mixed $default = null): mixed => $key === 'search' ? 'laptop' : $default
        );

        $resolver = $this->createMock(DataProviderResolver::class);
        $resolver->expects($this->once())
            ->method('fetch')
            ->with(
                'product.grid',
                $this->callback(function (array $config): bool {
                    return ($config['columns'] ?? null) === ['name' => []];
                }),
                $this->callback(function (array $params): bool {
                    return $params['page'] === 2
                        && $params['pageSize'] === 25
                        && $params['sort'] === 'created_at'
                        && $params['sortDir'] === 'desc'
                        && $params['filters'] === ['sku' => 'abc']
                        && $params['search'] === 'laptop';
                })
            )
            ->willReturn(['items' => [['id' => 1]], 'totalCount' => 7]);

        $loader = $this->makeLoader($resolver);
        $result = $loader->load(
            [
                'dataSource' => ['provider' => 'product.grid', 'config' => []],
                'columns' => ['name' => []],
            ],
            $request,
            2,
            25,
            'created_at',
            'desc',
            ['sku' => 'abc']
        );

        $this->assertSame(7, $result['totalCount']);
        $this->assertSame([['id' => 1]], $result['items']);
    }

    /**
     * FIX 1: the default-view seeding only works end-to-end if `filters` comes
     * from the explicit $filters argument, never from the raw request — a
     * request that disagrees with the passed-in $filters proves the request
     * is no longer consulted for filters (search still is; see above).
     */
    public function testFiltersComeFromExplicitParameterNotFromTheRequest(): void
    {
        $request = $this->createStub(RequestInterface::class);
        $request->method('getParam')->willReturnCallback(
            static fn (string $key, mixed $default = null): mixed => $key === 'filters' ? ['sku' => 'from-request'] : $default
        );

        $resolver = $this->createMock(DataProviderResolver::class);
        $resolver->expects($this->once())
            ->method('fetch')
            ->with(
                $this->anything(),
                $this->anything(),
                $this->callback(static fn (array $params): bool => $params['filters'] === ['sku' => 'from-param'])
            )
            ->willReturn(['items' => [], 'totalCount' => 0]);

        $loader = $this->makeLoader($resolver);
        $result = $loader->load(
            ['dataSource' => ['provider' => 'p', 'config' => []], 'columns' => []],
            $request,
            1,
            20,
            '',
            'asc',
            ['sku' => 'from-param']
        );

        $this->assertSame(['items' => [], 'totalCount' => 0], $result);
    }

    public function testProviderErrorFlagIsCarriedThrough(): void
    {
        $resolver = $this->createStub(DataProviderResolver::class);
        $resolver->method('fetch')->willReturn(['items' => [], 'totalCount' => 0, 'error' => true]);

        $result = $this->makeLoader($resolver)->load(
            ['dataSource' => ['provider' => 'p', 'config' => []], 'columns' => []],
            $this->createStub(RequestInterface::class),
            1,
            20,
            '',
            'asc',
            []
        );

        $this->assertTrue($result['error']);
    }

    private function makeLoader(DataProviderResolver $resolver): GridDataLoader
    {
        // The contractor added an event-manager dependency; support either
        // 1-arg or 2-arg constructor by reflection so this test survives both.
        $eventManager = $this->createStub(EventManagerInterface::class);
        $reflection = new \ReflectionClass(GridDataLoader::class);
        $params = $reflection->getConstructor()?->getParameters() ?? [];

        if (count($params) >= 2) {
            return new GridDataLoader($resolver, $eventManager);
        }

        // @phpstan-ignore-next-line — tolerate legacy single-arg constructor.
        return new GridDataLoader($resolver);
    }
}
