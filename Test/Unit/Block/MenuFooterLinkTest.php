<?php

declare(strict_types=1);

namespace Nebula\Core\Test\Unit\Block;

use Magento\Backend\Model\Menu;
use Magento\Backend\Model\Menu\Config as MenuConfig;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\App\ObjectManager as AppObjectManager;
use Magento\Framework\App\Route\ConfigInterface as RouteConfigInterface;
use Magento\Framework\ObjectManagerInterface;
use Magento\Framework\App\Request\Http as HttpRequest;
use Magento\Framework\Locale\ResolverInterface as LocaleResolverInterface;
use Magento\Framework\TestFramework\Unit\Helper\ObjectManager as UnitObjectManagerHelper;
use Magento\User\Model\User;
use PHPUnit\Framework\TestCase;
use Nebula\Core\Block\Menu as NebulaMenuBlock;
use Nebula\Component\Test\Unit\Double\AdminAuthSession;

/**
 * The sidebar footer offers the "What Nebula Pro adds" catalogue, and one switch has to remove it
 * along with every other Pro prompt (#251).
 *
 * The second test is the one that matters. This block caches its rendered HTML for a day, and has
 * been fixed three times for the same reason: a value the output depends on that the cache key does
 * not carry. Pinned items, menu position, and now this flag. A reseller turning the switch off and
 * still being shown the link is not a visible error, it is a stale page that looks fine.
 */
class MenuFooterLinkTest extends TestCase
{
    public function testTheSwitchDecidesWhetherTheSidebarOffersTheCatalogue(): void
    {
        $this->assertTrue($this->block(true)->isProMarketingEnabled());
        $this->assertFalse($this->block(false)->isProMarketingEnabled());
    }

    public function testTheCacheKeyCarriesTheSwitchSoTurningItOffIsVisibleImmediately(): void
    {
        $on = $this->block(true)->getCacheKeyInfo();
        $off = $this->block(false)->getCacheKeyInfo();

        $this->assertNotSame($on, $off, 'the cached sidebar would survive the switch being turned off');
        $this->assertContains('promarketing:1', $on);
        $this->assertContains('promarketing:0', $off);
    }

    /**
     * Two of core's backend block constructors reach for the global object manager when an optional
     * dependency is absent (`Backend\Block\Template` for the JSON and directory helpers, and
     * `Backend\Block\Menu` for the route config). A unit test has no application, so the instance is
     * set to a stub that hands back mocks and cleared again in tearDown. Nothing under test reads
     * any of them.
     */
    protected function setUp(): void
    {
        $objectManager = $this->createStub(ObjectManagerInterface::class);
        $objectManager->method('get')->willReturnCallback(
            fn (string $type): object => $this->createStub($type)
        );
        AppObjectManager::setInstance($objectManager);
    }

    protected function tearDown(): void
    {
        // setInstance() will not take null, and leaving a stub behind would hand the next test in
        // the process an object manager that answers everything with a mock.
        $instance = new \ReflectionProperty(AppObjectManager::class, '_instance');
        $instance->setValue(null, null);
    }

    private function block(bool $marketingEnabled): NebulaMenuBlock
    {
        $helper = new UnitObjectManagerHelper($this);

        $scopeConfig = $this->createStub(ScopeConfigInterface::class);
        $scopeConfig->method('isSetFlag')->willReturn($marketingEnabled);
        $scopeConfig->method('getValue')->willReturn(null);

        // Core declares getUser() only in a docblock, so the double is what makes it mockable.
        $user = $this->createStub(User::class);
        $user->method('getId')->willReturn(1);
        $authSession = $this->createStub(AdminAuthSession::class);
        $authSession->method('getUser')->willReturn($user);

        $locale = $this->createStub(LocaleResolverInterface::class);
        $locale->method('getLocale')->willReturn('en_US');

        $menuConfig = $this->createStub(MenuConfig::class);
        $menuConfig->method('getMenu')->willReturn($this->createStub(Menu::class));

        // An empty path is what makes the menu walk unreachable: the active-item resolver gives up
        // before it iterates, so the menu itself never has to be populated here.
        $request = $this->createStub(HttpRequest::class);
        $request->method('getOriginalPathInfo')->willReturn('');

        $context = $helper->getObject(
            \Magento\Backend\Block\Template\Context::class,
            ['request' => $request]
        );

        return $helper->getObject(NebulaMenuBlock::class, [
            'routeConfig' => $this->createStub(RouteConfigInterface::class),
            'context' => $context,
            'authSession' => $authSession,
            'menuConfig' => $menuConfig,
            'localeResolver' => $locale,
            'scopeConfig' => $scopeConfig,
        ]);
    }
}
