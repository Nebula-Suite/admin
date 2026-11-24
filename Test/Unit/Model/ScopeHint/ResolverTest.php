<?php

declare(strict_types=1);

namespace Nebula\Theme\Test\Unit\Model\ScopeHint;

use Magento\Framework\App\RequestInterface;
use Magento\Store\Api\Data\StoreInterface;
use Magento\Store\Api\Data\WebsiteInterface;
use Magento\Store\Model\StoreManagerInterface;
use Nebula\Theme\Model\ScopeHint\ConfigValues;
use Nebula\Theme\Model\ScopeHint\Resolver;
use Nebula\Theme\Model\ScopeHint\ValueFormatter;
use PHPUnit\Framework\TestCase;

/**
 * Where a config value comes from: inherited or overridden above, overrides below.
 */
class ResolverTest extends TestCase
{
    private const PATH = 'general/store_information/name';

    public function testAStoreViewWithoutItsOwnValueInheritsFromDefaultConfig(): void
    {
        $source = $this->resolver(['store' => '1'], default: 'Aurora')->above(self::PATH, null);

        self::assertNotNull($source);
        self::assertFalse($source['own']);
        self::assertSame('Aurora', $source['display']);
        self::assertSame('default', $source['parentType']);
        self::assertSame('Default Config', $source['parentName']);
    }

    public function testAStoreViewInheritsFromItsWebsiteWhenTheWebsiteSavedAValue(): void
    {
        $source = $this->resolver(['store' => '1'], default: 'Aurora', websites: [1 => 'Aurora EU'])
            ->above(self::PATH, null);

        self::assertNotNull($source);
        self::assertFalse($source['own']);
        self::assertSame('Aurora EU', $source['display']);
        self::assertSame('websites', $source['parentType']);
        self::assertSame(1, $source['parentId']);
        self::assertSame('Main Website', $source['parentName']);
    }

    public function testAStoreViewWithItsOwnValueOverridesTheParentValue(): void
    {
        $source = $this->resolver(['store' => '1'], default: 'Aurora', stores: [1 => 'Aurora NL'])
            ->above(self::PATH, null);

        self::assertNotNull($source);
        self::assertTrue($source['own']);
        self::assertFalse($source['same']);
        self::assertSame('Aurora NL', $source['display']);
        self::assertSame('Aurora', $source['parentDisplay']);
        self::assertSame('Default Config', $source['parentName']);
    }

    public function testAnOwnValueEqualToTheParentIsFlaggedAsTheSame(): void
    {
        $source = $this->resolver(['store' => '1'], default: 'Aurora', stores: [1 => 'Aurora'])
            ->above(self::PATH, null);

        self::assertNotNull($source);
        self::assertTrue($source['own']);
        self::assertTrue($source['same']);
    }

    public function testAWebsiteOverridesDefaultConfig(): void
    {
        $source = $this->resolver(['website' => '1'], default: 'Aurora', websites: [1 => 'Aurora EU'])
            ->above(self::PATH, null);

        self::assertNotNull($source);
        self::assertTrue($source['own']);
        self::assertSame('Aurora', $source['parentDisplay']);
        self::assertSame('default', $source['parentType']);
    }

    public function testNothingAboveDefaultConfigAndNoLineForAnEmptyInheritedValue(): void
    {
        self::assertNull($this->resolver([], default: 'Aurora')->above(self::PATH, null));
        self::assertNull($this->resolver(['store' => '1'], default: null)->above(self::PATH, null));
    }

    public function testBelowDefaultListsOnlyScopesThatDifferFromWhatTheyInherit(): void
    {
        $overrides = $this->resolver(
            [],
            default: 'Aurora',
            websites: [1 => 'Aurora EU'],
            stores: [1 => 'Aurora EU', 2 => 'Aurora DE']
        )->below(self::PATH, null);

        self::assertSame(
            [['websites', 'base', 'Aurora EU'], ['stores', 'de', 'Aurora DE']],
            array_map(static fn ($o): array => [$o->getScopeType(), $o->getScopeCode(), $o->getDisplayValue()], $overrides)
        );
    }

    public function testNothingBelowAStoreView(): void
    {
        self::assertSame([], $this->resolver(['store' => '1'], default: 'A', stores: [2 => 'B'])->below(self::PATH, null));
    }

    /**
     * @param array<string, string> $params Request params
     * @param array<int, string> $websites Saved website values
     * @param array<int, string> $stores Saved store view values
     */
    private function resolver(array $params, ?string $default, array $websites = [], array $stores = []): Resolver
    {
        $values = $this->createStub(ConfigValues::class);
        $values->method('saved')->willReturn(['websites' => $websites, 'stores' => $stores]);
        $values->method('defaultValue')->willReturn($default);
        $values->method('websiteValue')->willReturnCallback(
            static fn (string $path, int $id): ?string => $websites[$id] ?? $default
        );

        $website = $this->createStub(WebsiteInterface::class);
        $website->method('getId')->willReturn(1);
        $website->method('getCode')->willReturn('base');
        $website->method('getName')->willReturn('Main Website');

        $storeViews = [];
        foreach ([1 => 'nl', 2 => 'de'] as $id => $code) {
            $store = $this->createStub(StoreInterface::class);
            $store->method('getId')->willReturn($id);
            $store->method('getCode')->willReturn($code);
            $store->method('getName')->willReturn(strtoupper($code));
            $store->method('getWebsiteId')->willReturn(1);
            $storeViews[$id] = $store;
        }

        $storeManager = $this->createStub(StoreManagerInterface::class);
        $storeManager->method('getWebsites')->willReturn([1 => $website]);
        $storeManager->method('getWebsite')->willReturn($website);
        $storeManager->method('getStores')->willReturn($storeViews);
        $storeManager->method('getStore')->willReturnCallback(static fn ($id) => $storeViews[(int) $id]);

        $request = $this->createStub(RequestInterface::class);
        $request->method('getParam')->willReturnCallback(static fn (string $key) => $params[$key] ?? null);

        return new Resolver($values, new ValueFormatter(), $storeManager, $request);
    }
}
