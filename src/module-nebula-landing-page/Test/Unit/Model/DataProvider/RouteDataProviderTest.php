<?php

declare(strict_types=1);

namespace Nebula\LandingPage\Test\Unit\Model\DataProvider;

use Magento\Framework\Exception\NoSuchEntityException;
use Magento\UrlRewriteGraphQl\Model\DataProvider\EntityDataProviderComposite;
use Nebula\LandingPage\Api\V1\Data\LandingPageInterface;
use Nebula\LandingPage\Api\V1\LandingPageRepositoryInterface;
use Nebula\LandingPage\Model\DataProvider\RouteDataProvider;
use Nebula\LandingPage\Model\PageAvailability;
use Nebula\LandingPage\Model\Resolver\LandingPage as LandingPageResolver;
use Nebula\LandingPage\Model\Resolver\RouteTypeResolver;
use PHPUnit\Framework\TestCase;

class RouteDataProviderTest extends TestCase
{
    private LandingPageRepositoryInterface $repository;
    private PageAvailability $availability;
    private LandingPageResolver $resolver;
    private RouteDataProvider $provider;

    protected function setUp(): void
    {
        $this->repository = $this->createMock(LandingPageRepositoryInterface::class);
        $this->availability = $this->createMock(PageAvailability::class);
        $this->resolver = $this->createMock(LandingPageResolver::class);
        $this->provider = new RouteDataProvider($this->repository, $this->availability, $this->resolver);
    }

    public function testAServedPageIsReturnedWithTheTypeTheRoutableResolverReads(): void
    {
        $page = $this->createMock(LandingPageInterface::class);
        $this->repository->method('getById')->with(4)->willReturn($page);
        $this->availability->method('isAvailable')->with($page, 2)->willReturn(true);
        $this->resolver->method('dataFor')->with($page, 2)->willReturn(['page_id' => 4]);

        $data = $this->provider->getData('NEBULA_LANDING_PAGE', 4, null, 2);

        self::assertSame(4, $data['page_id']);
        self::assertSame(RouteTypeResolver::TYPE, $data['type_id']);
    }

    public function testAPageTheStoreViewDoesNotServeIsNotFound(): void
    {
        $this->repository->method('getById')->willReturn($this->createMock(LandingPageInterface::class));
        $this->availability->method('isAvailable')->willReturn(false);

        $this->expectException(NoSuchEntityException::class);
        $this->provider->getData('NEBULA_LANDING_PAGE', 4, null, 2);
    }

    public function testTheCompositeFindsTheProviderUnderTheKeyTheRouteQueryLooksUp(): void
    {
        $composite = new EntityDataProviderComposite(['nebula_landing_page' => $this->provider]);
        $page = $this->createMock(LandingPageInterface::class);
        $this->repository->method('getById')->willReturn($page);
        $this->availability->method('isAvailable')->willReturn(true);
        $this->resolver->method('dataFor')->willReturn([]);

        self::assertSame(
            RouteTypeResolver::TYPE,
            $composite->getData('NEBULA_LANDING_PAGE', 4, null, 2)['type_id']
        );
    }

    public function testDiRegistersTheProviderUnderTheSanitizedRewriteType(): void
    {
        $di = simplexml_load_file(__DIR__ . '/../../../../etc/di.xml');
        $items = $di->xpath(
            '//type[@name="Magento\UrlRewriteGraphQl\Model\DataProvider\EntityDataProviderComposite"]'
            . '//item[@name="nebula_landing_page"]'
        );

        self::assertCount(1, $items);
        self::assertSame(RouteDataProvider::class, (string) $items[0]);
    }

    public function testDiRegistersTheTypeResolverInTheGraphqlAreaWhereCoreKeepsItsOwn(): void
    {
        $di = simplexml_load_file(__DIR__ . '/../../../../etc/graphql/di.xml');
        $items = $di->xpath(
            '//type[@name="Magento\\UrlRewriteGraphQl\\Model\\RoutableInterfaceTypeResolver"]'
            . '//item[@name="nebula_landing_page_type_resolver"]'
        );

        self::assertCount(1, $items);
        self::assertSame(RouteTypeResolver::class, (string) $items[0]);
    }

    public function testTheTypeResolverNamesOnlyLandingPageData(): void
    {
        $resolver = new RouteTypeResolver();

        self::assertSame('NebulaLandingPage', $resolver->resolveType(['type_id' => 'NEBULA_LANDING_PAGE']));
        self::assertSame('', $resolver->resolveType(['type_id' => 'CMS_PAGE']));
    }
}
