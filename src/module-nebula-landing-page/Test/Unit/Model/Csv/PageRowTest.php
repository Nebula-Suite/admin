<?php

declare(strict_types=1);

namespace Nebula\LandingPage\Test\Unit\Model\Csv;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Filter\TranslitUrl;
use Magento\Framework\Model\Context;
use Magento\Framework\Registry;
use Magento\Framework\Stdlib\DateTime\TimezoneInterface;
use Magento\Framework\Exception\LocalizedException;
use Nebula\LandingPage\Api\V1\Csv\ColumnProviderInterface;
use Nebula\LandingPage\Api\V1\Data\LandingPageInterface;
use Nebula\LandingPage\Model\CampaignTime;
use Nebula\LandingPage\Model\Csv\PageRow;
use Nebula\LandingPage\Model\LandingPage;
use Nebula\LandingPage\Model\UrlKey;
use PHPUnit\Framework\TestCase;

class PageRowTest extends TestCase
{
    private const STORES = ['admin' => 0, 'default' => 1, 'nl' => 2];

    private PageRow $row;

    protected function setUp(): void
    {
        $timezone = $this->createMock(TimezoneInterface::class);
        $timezone->method('getConfigTimezone')->willReturn('Europe/Amsterdam');
        $timezone->method('date')->willThrowException(new \Exception('unparsable'));

        $this->row = new PageRow(
            new UrlKey(new TranslitUrl($this->createMock(ScopeConfigInterface::class))),
            new CampaignTime($timezone)
        );
    }

    /**
     * Skips _construct(), which would reach for the ObjectManager to bind the resource model.
     */
    private function page(): LandingPage
    {
        return new class (
            $this->createMock(Context::class),
            $this->createMock(Registry::class)
        ) extends LandingPage {
            protected function _construct(): void
            {
            }
        };
    }

    public function testIdentityIsTheNormalisedUrlKey(): void
    {
        self::assertSame('summer-sale', $this->row->identity(['url_key' => ' Summer Sale ']));
        self::assertSame('', $this->row->identity(['title' => 'No key']));
    }

    public function testNewPageNeedsTitleAndStoreViews(): void
    {
        $errors = $this->row->errors(['url_key' => 'sale'], self::STORES, true);

        self::assertSame(['title', 'store_codes'], array_keys($errors));
    }

    public function testExistingPageMayOmitEverythingButTheKey(): void
    {
        self::assertSame([], $this->row->errors(['url_key' => 'sale'], self::STORES, false));
    }

    public function testRowWithoutKeyIsRefused(): void
    {
        self::assertArrayHasKey('url_key', $this->row->errors(['title' => 'x', 'store_codes' => 'default'], self::STORES, true));
    }

    public function testUnknownStoreCodeAndMalformedValuesAreReported(): void
    {
        $errors = $this->row->errors([
            'url_key' => 'sale',
            'store_codes' => 'default|de',
            'store_url_keys' => 'nl=|xx=foo',
            'is_active' => 'yes',
            'display_mode' => 'grid',
            'canonical_mode' => 'other',
            'window_redirect_type' => '307',
            'active_from' => 'not a date',
        ], self::STORES, false);

        self::assertEqualsCanonicalizing(
            ['store_codes', 'store_url_keys', 'is_active', 'display_mode', 'canonical_mode', 'window_redirect_type', 'active_from'],
            array_keys($errors)
        );
    }

    public function testValidRowHasNoErrors(): void
    {
        $errors = $this->row->errors([
            'url_key' => 'sale',
            'title' => 'Sale',
            'store_codes' => 'admin',
            'store_url_keys' => 'nl=uitverkoop',
            'is_active' => '1',
            'display_mode' => 'both',
            'canonical_mode' => 'self',
            'window_redirect_type' => '',
            'active_from' => '2026-06-01 09:00:00',
        ], self::STORES, true);

        self::assertSame([], $errors);
    }

    public function testPostBuiltFromRow(): void
    {
        $post = $this->row->toPost([
            'url_key' => 'Summer Sale',
            'title' => 'Summer',
            'store_codes' => 'default|nl',
            'store_url_keys' => 'nl=zomer',
            'sku_list' => 'A|B',
        ], self::STORES, null, [7]);

        self::assertSame('summer-sale', $post['url_key']);
        self::assertSame([1, 2], $post['store_id']);
        self::assertSame([2 => 'zomer'], $post['store_url_keys']);
        self::assertSame(['A', 'B'], $post['sku_list']);
        self::assertSame([7], $post['hub_page_ids']);
        self::assertArrayNotHasKey('heading', $post);
    }

    /**
     * A column missing from the file must not wipe what the page has.
     */
    public function testMissingRelationColumnsKeepTheStoredValues(): void
    {
        $page = $this->page();
        $page->setStoreIds([1, 2]);
        $page->setHubPageIds([4, 5]);

        $post = $this->row->toPost(['url_key' => 'sale'], self::STORES, $page, null);

        self::assertSame([1, 2], $post['store_id']);
        self::assertSame([4, 5], $post['hub_page_ids']);
        self::assertArrayNotHasKey('store_url_keys', $post);
        self::assertArrayNotHasKey('sku_list', $post);
    }

    public function testHubKeysAreNullWithoutTheColumn(): void
    {
        self::assertNull($this->row->hubKeys(['url_key' => 'a']));
        self::assertSame(['b', 'c-d'], $this->row->hubKeys(['hub_pages' => 'b| C D |']));
        self::assertSame([], $this->row->hubKeys(['hub_pages' => '']));
    }

    public function testExportRowRoundTripsThroughTheImportSide(): void
    {
        $page = $this->page();
        $page->setUrlKey('summer-sale')->setTitle('Summer')->setIsActive(true)->setLayout('1column');
        $page->setStoreIds([0, 2])->replaceStoreUrlKeyMap([1 => 'summer-sale', 2 => 'zomer'])->setSkuList("A\nB");
        $page->setActiveFrom('2026-05-31 22:00:00');

        $exported = $this->row->fromPage($page, [1 => 'default', 2 => 'nl'], ['sales']);

        self::assertSame(PageRow::COLUMNS, array_keys($exported));
        self::assertSame('admin|nl', $exported['store_codes']);
        self::assertSame('nl=zomer', $exported['store_url_keys']);
        self::assertSame('A|B', $exported['sku_list']);
        self::assertSame('sales', $exported['hub_pages']);
        self::assertSame('2026-06-01 00:00:00', $exported['active_from']);
        self::assertSame('', $exported['active_to']);
        self::assertSame([], $this->row->errors($exported, self::STORES, true));

        $post = $this->row->toPost($exported, self::STORES, null, null);
        self::assertSame([0, 2], $post['store_id']);
        self::assertSame([2 => 'zomer'], $post['store_url_keys']);
        self::assertSame(['A', 'B'], $post['sku_list']);
        self::assertSame(LandingPageInterface::DISPLAY_MODE_BOTH, $post['display_mode']);
    }

    private function rowWith(array $providers): PageRow
    {
        $timezone = $this->createMock(TimezoneInterface::class);
        $timezone->method('getConfigTimezone')->willReturn('Europe/Amsterdam');

        return new PageRow(
            new UrlKey(new TranslitUrl($this->createMock(ScopeConfigInterface::class))),
            new CampaignTime($timezone),
            $providers
        );
    }

    /**
     * A provider with one column, "pro_sort", that must be a number and is stored from the post.
     */
    private function sortProvider(string $column = 'pro_sort'): ColumnProviderInterface
    {
        return new class ($column) implements ColumnProviderInterface {
            public function __construct(private readonly string $column)
            {
            }

            public function columns(): array
            {
                return [$this->column];
            }

            public function errors(array $row, array $storeIdByCode, bool $isNew): array
            {
                return isset($row[$this->column]) && !is_numeric($row[$this->column])
                    ? [$this->column => 'not a number']
                    : [];
            }

            public function toPost(array $row, array $storeIdByCode, ?LandingPageInterface $existing): array
            {
                return array_key_exists($this->column, $row) ? [$this->column => (int) $row[$this->column]] : [];
            }

            public function fromPage(LandingPageInterface $page): array
            {
                return [$this->column => '5'];
            }
        };
    }

    public function testProviderColumnRoundTrips(): void
    {
        $row = $this->rowWith(['pro' => $this->sortProvider()]);
        $page = $this->page();
        $page->setUrlKey('sale')->setTitle('Sale')->setStoreIds([1]);

        self::assertSame([...PageRow::COLUMNS, 'pro_sort'], $row->columns());

        $exported = $row->fromPage($page, [1 => 'default'], []);
        self::assertSame(array_merge(PageRow::COLUMNS, ['pro_sort']), array_keys($exported));
        self::assertSame('5', $exported['pro_sort']);
        self::assertSame([], $row->errors($exported, self::STORES, true));
        self::assertSame(5, $row->toPost($exported, self::STORES, null, null)['pro_sort']);
    }

    public function testProviderErrorsAndMissingColumn(): void
    {
        $row = $this->rowWith(['pro' => $this->sortProvider()]);

        self::assertSame(
            ['pro_sort' => 'not a number'],
            $row->errors(['url_key' => 'sale', 'pro_sort' => 'x'], self::STORES, false)
        );
        self::assertArrayNotHasKey('pro_sort', $row->toPost(['url_key' => 'sale'], self::STORES, null, null));
    }

    public function testProviderRepeatingAColumnIsRefused(): void
    {
        $this->expectException(LocalizedException::class);

        $this->rowWith(['a' => $this->sortProvider('title')])->columns();
    }

    public function testProviderMayNotOverwriteABuiltInPostKey(): void
    {
        $provider = new class implements ColumnProviderInterface {
            public function columns(): array
            {
                return ['pro_x'];
            }

            public function errors(array $row, array $storeIdByCode, bool $isNew): array
            {
                return [];
            }

            public function toPost(array $row, array $storeIdByCode, ?LandingPageInterface $existing): array
            {
                return ['url_key' => 'hijacked'];
            }

            public function fromPage(LandingPageInterface $page): array
            {
                return [];
            }
        };

        $this->expectException(LocalizedException::class);

        $this->rowWith(['pro' => $provider])->toPost(['url_key' => 'sale'], self::STORES, null, null);
    }

    public function testProviderRepeatingItsOwnColumnIsRefused(): void
    {
        $provider = new class implements ColumnProviderInterface {
            public function columns(): array
            {
                return ['pro_x', 'pro_x'];
            }

            public function errors(array $row, array $storeIdByCode, bool $isNew): array
            {
                return [];
            }

            public function toPost(array $row, array $storeIdByCode, ?LandingPageInterface $existing): array
            {
                return [];
            }

            public function fromPage(LandingPageInterface $page): array
            {
                return [];
            }
        };

        $this->expectException(LocalizedException::class);

        $this->rowWith(['pro' => $provider])->columns();
    }
}
