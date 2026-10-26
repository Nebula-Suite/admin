<?php

declare(strict_types=1);

namespace Nebula\LandingPage\Test\Unit\Model;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Store\Model\Store;
use Magento\Store\Model\StoreManagerInterface;
use Nebula\LandingPage\Api\V1\Data\LandingPageInterface;
use Nebula\LandingPage\Model\Hreflang;
use Nebula\LandingPage\Model\PageAvailability;
use Nebula\LandingPage\Model\StoreUrlKey;
use Nebula\LandingPage\Model\TargetStoreIds;
use PHPUnit\Framework\TestCase;

class HreflangTest extends TestCase
{
    /** @var array<int, array{url: string, locale: string, active: bool}> */
    private array $stores = [
        1 => ['url' => 'https://example.test/en/', 'locale' => 'en_US', 'active' => true],
        2 => ['url' => 'https://example.test/nl/', 'locale' => 'nl_NL', 'active' => true],
        3 => ['url' => 'https://example.test/de/', 'locale' => 'de_DE', 'active' => true],
        4 => ['url' => 'https://example.test/us/', 'locale' => 'en_US', 'active' => true],
    ];

    /** @var int[] */
    private array $unavailable = [];

    private int $currentStoreId = 1;

    /**
     * @param int[] $storeIds
     * @param array<int, string> $keys
     * @param string $mode
     * @return array<string, string>
     */
    private function alternates(array $storeIds, array $keys = [], string $mode = LandingPageInterface::CANONICAL_SELF): array
    {
        $storeMocks = [];
        foreach ($this->stores as $id => $data) {
            $store = $this->createMock(Store::class);
            $store->method('getId')->willReturn($id);
            $store->method('getBaseUrl')->willReturn($data['url']);
            $store->method('isActive')->willReturn($data['active']);
            $storeMocks[$id] = $store;
        }

        $storeManager = $this->createMock(StoreManagerInterface::class);
        $storeManager->method('getStore')->willReturnCallback(
            fn ($id = null) => $storeMocks[$id ?? $this->currentStoreId]
        );
        $storeManager->method('getDefaultStoreView')->willReturn($storeMocks[1]);

        $config = $this->createMock(ScopeConfigInterface::class);
        $config->method('getValue')->willReturnCallback(
            fn (string $path, string $scope, int $id) => $this->stores[$id]['locale']
        );

        $targets = $this->createMock(TargetStoreIds::class);
        $targets->method('for')->willReturn($storeIds);

        $availability = $this->createMock(PageAvailability::class);
        $availability->method('isAvailable')->willReturnCallback(
            fn (LandingPageInterface $page, int $id) => !in_array($id, $this->unavailable, true)
        );

        $page = $this->createMock(LandingPageInterface::class);
        $page->method('getCanonicalMode')->willReturn($mode);
        $page->method('getUrlKey')->willReturn('black-friday');
        $page->method('storeUrlKeyMap')->willReturn($keys);

        $hreflang = new Hreflang($storeManager, $config, $targets, new StoreUrlKey($targets), $availability);

        return $hreflang->for($page);
    }

    public function testEachLanguageGetsItsOwnUrlKeyPlusXDefault(): void
    {
        self::assertSame(
            [
                'en-US' => 'https://example.test/en/black-friday',
                'nl-NL' => 'https://example.test/nl/zwarte-vrijdag',
                'x-default' => 'https://example.test/en/black-friday',
            ],
            $this->alternates([1, 2], [1 => 'black-friday', 2 => 'zwarte-vrijdag'])
        );
    }

    public function testOneLanguageNeedsNoAlternates(): void
    {
        self::assertSame([], $this->alternates([1]));
        self::assertSame([], $this->alternates([1, 4]));
    }

    public function testViewsWhereThePageDoesNotRenderAreLeftOut(): void
    {
        $this->unavailable = [3];
        $this->stores[2]['active'] = false;

        self::assertSame([], $this->alternates([1, 2, 3]));
    }

    public function testXDefaultIsOmittedWhenTheDefaultViewIsNotAnAlternate(): void
    {
        self::assertSame(
            ['nl-NL' => 'https://example.test/nl/black-friday', 'de-DE' => 'https://example.test/de/black-friday'],
            $this->alternates([2, 3])
        );
    }

    public function testTheRenderedViewWinsItsLanguage(): void
    {
        $this->currentStoreId = 4;

        self::assertSame('https://example.test/us/black-friday', $this->alternates([1, 2, 4])['en-US']);
    }

    public function testNoAlternatesWhenTheCanonicalPointsElsewhere(): void
    {
        self::assertSame([], $this->alternates([1, 2], [], LandingPageInterface::CANONICAL_CUSTOM));
        self::assertSame([], $this->alternates([1, 2], [], LandingPageInterface::CANONICAL_NONE));
    }
}
