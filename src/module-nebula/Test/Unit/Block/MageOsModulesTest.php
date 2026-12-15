<?php

declare(strict_types=1);

namespace Nebula\Core\Test\Unit\Block;

use Magento\Framework\App\ObjectManager as AppObjectManager;
use Magento\Framework\ObjectManagerInterface;
use Magento\Framework\Module\ModuleListInterface;
use Magento\Framework\TestFramework\Unit\Helper\ObjectManager as UnitObjectManagerHelper;
use Nebula\Core\Block\Adminhtml\Notice\MageOsModules;
use PHPUnit\Framework\TestCase;

/**
 * The MageOS notice lists the enabled MageOS_* modules with the command that disables them, and
 * says nothing once none are enabled.
 */
class MageOsModulesTest extends TestCase
{
    public function testItListsOnlyMageOsModulesSorted(): void
    {
        $block = $this->block(['Magento_Backend', 'MageOS_Wishlist', 'Nebula_Core', 'MageOS_Admin', 'MageOSish_Other']);

        $this->assertSame(['MageOS_Admin', 'MageOS_Wishlist'], $block->getModules());
    }

    public function testTheCommandNamesEveryListedModule(): void
    {
        $block = $this->block(['MageOS_B', 'MageOS_A']);

        $this->assertSame('bin/magento module:disable MageOS_A MageOS_B', $block->getDisableCommand());
    }

    public function testItRendersNothingWithoutMageOsModules(): void
    {
        $block = $this->block(['Magento_Backend', 'Nebula_Core']);

        $this->assertSame([], $block->getModules());
        $this->assertSame('', $block->toHtml());
    }

    /**
     * Core's backend Template constructor reaches for the global object manager for two helpers
     * this block never uses, and a unit test has no application.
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
        (new \ReflectionProperty(AppObjectManager::class, '_instance'))->setValue(null, null);
    }

    /**
     * @param string[] $enabled
     * @return \Nebula\Core\Block\Adminhtml\Notice\MageOsModules
     */
    private function block(array $enabled): MageOsModules
    {
        $moduleList = $this->createStub(ModuleListInterface::class);
        $moduleList->method('getNames')->willReturn($enabled);

        return (new UnitObjectManagerHelper($this))->getObject(MageOsModules::class, [
            'moduleList' => $moduleList,
        ]);
    }
}
