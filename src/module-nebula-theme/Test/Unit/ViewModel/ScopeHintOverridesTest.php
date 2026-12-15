<?php

declare(strict_types=1);

namespace Nebula\Theme\Test\Unit\ViewModel;

use Magento\Backend\Model\UrlInterface;
use Magento\Framework\App\RequestInterface;
use Magento\Store\Api\Data\WebsiteInterface;
use Magento\Store\Model\StoreManagerInterface;
use Nebula\Theme\ViewModel\ScopeHintOverrides;
use PHPUnit\Framework\TestCase;

/**
 * The config overrides popover lists one row per distinct value, not one per store view.
 */
class ScopeHintOverridesTest extends TestCase
{
    public function testStoreViewsOnTheSameValueShareOneGroup(): void
    {
        $groups = $this->viewModel()->group([
            $this->override('stores', 'en', 'English', 1, 'base', 'Aurora Beauty'),
            $this->override('stores', 'nl', 'Nederlands', 2, 'base', 'Aurora Beauty'),
            $this->override('stores', 'b2b', 'B2B', 3, 'b2b', 'Aurora Salon'),
        ]);

        self::assertCount(2, $groups);
        self::assertSame(['en', 'nl'], array_column($groups[0]['items'], 'code'));
        self::assertSame(['Base Website'], $groups[0]['websites']);
        self::assertSame(['b2b'], array_column($groups[1]['items'], 'code'));
    }

    public function testTheLargestGroupComesFirst(): void
    {
        $groups = $this->viewModel()->group([
            $this->override('stores', 'a', 'A', 1, 'base', 'One'),
            $this->override('stores', 'b', 'B', 2, 'base', 'Two'),
            $this->override('stores', 'c', 'C', 3, 'base', 'Two'),
        ]);

        self::assertSame('Two', $groups[0]['display']);
    }

    public function testAStoreViewThatRepeatsItsWebsitesOverrideIsNotListed(): void
    {
        $groups = $this->viewModel()->group([
            $this->override('websites', 'base', 'Base Website', 1, 'base', 'Aurora'),
            $this->override('stores', 'en', 'English', 1, 'base', 'Aurora'),
            $this->override('stores', 'nl', 'Dutch', 2, 'base', 'Aurora NL'),
        ]);

        self::assertSame(2, $this->viewModel()->countItems($groups));
        self::assertSame(['base'], array_column($groups[0]['items'], 'code'));
        self::assertSame(['nl'], array_column($groups[1]['items'], 'code'));
    }

    public function testASameValueOnAnotherWebsiteIsKeptAndBothWebsitesAreNamed(): void
    {
        $groups = $this->viewModel()->group([
            $this->override('stores', 'en', 'English', 1, 'base', 'Aurora'),
            $this->override('stores', 'b2b', 'B2B', 3, 'b2b', 'Aurora'),
        ]);

        self::assertCount(1, $groups);
        self::assertSame(['Base Website', 'B2B Website'], $groups[0]['websites']);
    }

    public function testStructuredValuesGroupByContent(): void
    {
        $groups = $this->viewModel()->group([
            $this->override('stores', 'a', 'A', 1, 'base', ['x', 'y']),
            $this->override('stores', 'b', 'B', 2, 'base', ['x', 'y']),
        ]);

        self::assertCount(1, $groups);
    }

    public function testEmptyInputGivesNoGroupsAndFlagsWebsiteScopes(): void
    {
        $viewModel = $this->viewModel();

        self::assertSame([], $viewModel->group([]));
        self::assertFalse($viewModel->hasWebsiteScope($viewModel->group([
            $this->override('stores', 'a', 'A', 1, 'base', 'One'),
        ])));
        self::assertTrue($viewModel->hasWebsiteScope($viewModel->group([
            $this->override('websites', 'base', 'Base Website', 1, 'base', 'One'),
        ])));
    }

    public function testEditUrlOpensTheSectionAtTheScopeAndTargetsTheFieldRow(): void
    {
        $viewModel = $this->viewModel();
        $store = ['type' => 'stores', 'id' => 2, 'code' => 'nl', 'name' => 'Nederlands', 'website' => 'Base'];
        $website = ['type' => 'websites', 'id' => 1, 'code' => 'base', 'name' => 'Base', 'website' => 'Base'];

        self::assertSame(
            '/admin/adminhtml/system_config/edit/section=general/store=2#row_general_store_information_name',
            $viewModel->editUrl($store, 'scopehint-panel-general_store_information_name')
        );
        self::assertSame(
            '/admin/adminhtml/system_config/edit/section=general/website=1',
            $viewModel->editUrl($website, 'elsewhere')
        );
    }

    private function viewModel(): ScopeHintOverrides
    {
        $websites = [];
        foreach (['base' => 'Base Website', 'b2b' => 'B2B Website'] as $code => $name) {
            $website = $this->createStub(WebsiteInterface::class);
            $website->method('getName')->willReturn($name);
            $websites[$code] = $website;
        }
        $storeManager = $this->createStub(StoreManagerInterface::class);
        $storeManager->method('getWebsites')->willReturn($websites);

        $url = $this->createStub(UrlInterface::class);
        $url->method('getUrl')->willReturnCallback(
            static fn (string $route, array $params): string => '/admin/' . $route . '/' . http_build_query($params, '', '/')
        );
        $request = $this->createStub(RequestInterface::class);
        $request->method('getParam')->willReturn('general');

        return new ScopeHintOverrides($storeManager, $url, $request);
    }

    private function override(string $type, string $code, string $name, int $id, string $website, mixed $raw): object
    {
        return new class ($type, $code, $name, $id, $website, $raw) {
            public function __construct(
                private readonly string $type,
                private readonly string $code,
                private readonly string $name,
                private readonly int $id,
                private readonly string $website,
                private readonly mixed $raw
            ) {
            }

            public function getScopeType(): string
            {
                return $this->type;
            }

            public function getScopeCode(): string
            {
                return $this->code;
            }

            public function getScopeName(): string
            {
                return $this->name;
            }

            public function getScopeId(): int
            {
                return $this->id;
            }

            public function getWebsiteCode(): string
            {
                return $this->website;
            }

            public function getRawValue(): mixed
            {
                return $this->raw;
            }

            public function getDisplayValue(): string
            {
                return is_array($this->raw) ? implode(', ', $this->raw) : (string) $this->raw;
            }
        };
    }
}
