<?php

declare(strict_types=1);

namespace Nebula\Component\Test\Unit\Model\Diagnostics;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DB\Adapter\AdapterInterface;
use Magento\Framework\DB\Select;
use Magento\Framework\Module\ModuleListInterface;
use Magento\Store\Api\Data\StoreInterface;
use Magento\Store\Model\StoreManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Nebula\Component\Model\Diagnostics\StorefrontPairingCheck;

/**
 * The check exists because the failure it reports is invisible, so the thing that matters most is
 * that it FIRES. On the install it was written for the companion package happened to be present, so
 * the command printed OK and proved nothing at all; these are the cases that prove it.
 */
class StorefrontPairingCheckTest extends TestCase
{
    private const PAIRING = [
        'nft_pro' => [
            'theme' => 'Nebula/Storefront',
            'requires' => 'Nebula_StorefrontPro',
            'when' => ['Nebula_CmsFrontend', 'Nebula_MenuManager'],
            'because' => 'Three features fail silently.',
        ],
    ];

    /**
     * @param string[] $enabledModules
     * @param array<string, string> $themeByStore store code => theme id
     * @param array<string, string> $themeCodes theme id => theme code
     * @param array<string, array<string, mixed>> $pairings
     */
    private function check(
        array $enabledModules,
        array $themeByStore,
        array $themeCodes,
        array $pairings = self::PAIRING
    ): StorefrontPairingCheck {
        $moduleList = $this->createStub(ModuleListInterface::class);
        $moduleList->method('has')->willReturnCallback(
            static fn (string $name): bool => in_array($name, $enabledModules, true)
        );

        $stores = [];
        foreach (array_keys($themeByStore) as $code) {
            $store = $this->createStub(StoreInterface::class);
            $store->method('getCode')->willReturn($code);
            $stores[] = $store;
        }

        $storeManager = $this->createStub(StoreManagerInterface::class);
        $storeManager->method('getStores')->willReturn($stores);

        $scopeConfig = $this->createStub(ScopeConfigInterface::class);
        $scopeConfig->method('getValue')->willReturnCallback(
            static fn (string $path, string $scope, $code) => $themeByStore[(string) $code] ?? ''
        );

        $rows = [];
        foreach ($themeCodes as $id => $path) {
            $rows[] = ['theme_id' => $id, 'theme_path' => $path];
        }

        $connection = $this->createStub(AdapterInterface::class);
        $connection->method('select')->willReturn($this->createStub(Select::class));
        $connection->method('fetchAll')->willReturn($rows);

        $resource = $this->createStub(ResourceConnection::class);
        $resource->method('getConnection')->willReturn($connection);
        $resource->method('getTableName')->willReturn('theme');

        return new StorefrontPairingCheck(
            $moduleList,
            $scopeConfig,
            $storeManager,
            $resource,
            $pairings
        );
    }

    public function testItReportsAMissingCompanionWhenTheThemeIsActiveAndADependentModuleIsOn(): void
    {
        $findings = $this->check(
            ['Nebula_CmsFrontend'],
            ['default' => '7'],
            ['7' => 'Nebula/Storefront']
        )->findings();

        self::assertCount(1, $findings);
        self::assertSame('Nebula_StorefrontPro', $findings[0]['requires']);
        self::assertSame(['default'], $findings[0]['stores']);
        self::assertSame(['Nebula_CmsFrontend'], $findings[0]['enabled']);
    }

    public function testItSaysNothingWhenTheCompanionIsInstalled(): void
    {
        self::assertSame([], $this->check(
            ['Nebula_CmsFrontend', 'Nebula_StorefrontPro'],
            ['default' => '7'],
            ['7' => 'Nebula/Storefront']
        )->findings());
    }

    /**
     * An install on another theme is not missing anything. A check that complains there is a check
     * people learn to ignore.
     */
    public function testItSaysNothingWhenTheThemeIsNotActiveAnywhere(): void
    {
        self::assertSame([], $this->check(
            ['Nebula_CmsFrontend'],
            ['default' => '4'],
            ['4' => 'Magento/luma', '7' => 'Nebula/Storefront']
        )->findings());
    }

    /** The companion only matters to the modules that need it. */
    public function testItSaysNothingWhenNoDependentModuleIsEnabled(): void
    {
        self::assertSame([], $this->check(
            ['Nebula_Form'],
            ['default' => '7'],
            ['7' => 'Nebula/Storefront']
        )->findings());
    }

    /**
     * A theme can be active on one store view and not another, and "the theme is active" is only
     * true where it is. Reporting every store view would make the fix look bigger than it is.
     */
    public function testItNamesOnlyTheStoreViewsActuallyUsingTheTheme(): void
    {
        $findings = $this->check(
            ['Nebula_CmsFrontend'],
            ['nft_store' => '7', 'luma_store' => '4'],
            ['7' => 'Nebula/Storefront', '4' => 'Magento/luma']
        )->findings();

        self::assertSame(['nft_store'], $findings[0]['stores']);
    }

    public function testEveryDependentModuleThatIsOnIsNamed(): void
    {
        $findings = $this->check(
            ['Nebula_CmsFrontend', 'Nebula_MenuManager'],
            ['default' => '7'],
            ['7' => 'Nebula/Storefront']
        )->findings();

        self::assertSame(
            ['Nebula_CmsFrontend', 'Nebula_MenuManager'],
            $findings[0]['enabled']
        );
    }

    /** A theme row that will not load is a different problem, not a packaging report. */
    public function testAnUnresolvableThemeIsNotReportedAsAMissingPackage(): void
    {
        self::assertSame([], $this->check(
            ['Nebula_CmsFrontend'],
            ['default' => '99'],
            []
        )->findings());
    }

    /** The CMS in the free packages registers these names and needs no companion. */
    public function testShippedPairingSaysNothingForTheCmsWithoutPro(): void
    {
        self::assertSame([], $this->check(
            ['Nebula_Cms', 'Nebula_CmsFrontend'],
            ['default' => '7'],
            ['7' => 'Nebula/Storefront'],
            $this->shippedPairings()
        )->findings());
    }

    /** @param string[] $cmsModules */
    #[DataProvider('proCmsModules')]
    public function testShippedPairingSaysNothingForProCmsWithTheCompanion(array $cmsModules): void
    {
        self::assertSame([], $this->check(
            [...$cmsModules, 'Nebula_StorefrontPro'],
            ['default' => '7'],
            ['7' => 'Nebula/Storefront'],
            $this->shippedPairings()
        )->findings());
    }

    /** @return array<string, array{string[]}> */
    public static function proCmsModules(): array
    {
        return [
            'one Pro CMS package' => [['Nebula_Cms', 'Nebula_CmsFrontend']],
            'Pro beside the free CMS' => [['Nebula_Cms', 'Nebula_CmsFrontend', 'Nebula_CmsPro']],
        ];
    }

    public function testShippedPairingReportsProCmsWithoutTheCompanion(): void
    {
        $findings = $this->check(
            ['Nebula_Cms', 'Nebula_CmsFrontend', 'Nebula_CmsPro'],
            ['default' => '7'],
            ['7' => 'Nebula/Storefront'],
            $this->shippedPairings()
        )->findings();

        self::assertCount(1, $findings);
        self::assertSame('Nebula_StorefrontPro', $findings[0]['requires']);
        self::assertSame(['Nebula_CmsPro'], $findings[0]['enabled']);
    }

    /**
     * Expected names are hardcoded because CI has no sibling theme checkout: this pins the wiring
     * to the names, it does not prove they are registered.
     */
    public function testShippedNftPairingNamesTheRenamedThemeAndModule(): void
    {
        $pairing = $this->shippedPairings()['nft_pro'];

        self::assertSame('Nebula/Storefront', $pairing['theme']);
        self::assertSame('Nebula_StorefrontPro', $pairing['requires']);
    }

    /**
     * The pairing as di.xml declares it.
     *
     * @return array<string, array<string, mixed>>
     */
    private function shippedPairings(): array
    {
        $di = simplexml_load_file(__DIR__ . '/../../../../etc/di.xml');
        $items = $di->xpath(
            '//type[@name="Nebula\\Component\\Model\\Diagnostics\\StorefrontPairingCheck"]'
            . '//item[@name="nft_pro"]/item'
        );

        $pairing = [];
        foreach ($items as $item) {
            $pairing[(string) $item['name']] = $item->item->count() === 0
                ? trim((string) $item)
                : array_values(array_map('trim', array_map('strval', iterator_to_array($item->item, false))));
        }

        return ['nft_pro' => $pairing];
    }
}
