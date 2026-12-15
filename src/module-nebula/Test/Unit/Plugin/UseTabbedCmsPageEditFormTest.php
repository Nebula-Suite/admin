<?php

declare(strict_types=1);

namespace Nebula\Core\Test\Unit\Plugin;

use Magento\Framework\App\Config\ScopeConfigInterface;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Nebula\Core\Api\V1\AdminThemeStateInterface;
use Nebula\Core\Plugin\UseTabbedCmsPageEditForm;
use Nebula\Form\Block\Form;

class UseTabbedCmsPageEditFormTest extends TestCase
{
    private MockObject $scopeConfig;

    private UseTabbedCmsPageEditForm $plugin;

    protected function setUp(): void
    {
        $this->scopeConfig = $this->createMock(ScopeConfigInterface::class);
        $this->plugin = new UseTabbedCmsPageEditForm($this->scopeConfig, $this->themeState(true));
    }

    public function testLeavesOtherFormIdentifiersUnchanged(): void
    {
        $this->scopeConfig->expects($this->never())->method('isSetFlag');

        $result = $this->plugin->afterGetFormId(
            $this->createStub(Form::class),
            'cms_block_edit'
        );

        $this->assertSame('cms_block_edit', $result);
    }

    public function testKeepsDefaultCmsPageFormWhenFeatureIsDisabled(): void
    {
        $this->scopeConfig->expects($this->once())
            ->method('isSetFlag')
            ->with('nebula/theme/use_tabbed_edit_layouts')
            ->willReturn(false);

        $result = $this->plugin->afterGetFormId(
            $this->createStub(Form::class),
            'cms_page_edit'
        );

        $this->assertSame('cms_page_edit', $result);
    }

    public function testSwapsCmsPageFormToTabbedVariantWhenFeatureIsEnabled(): void
    {
        $this->scopeConfig->expects($this->once())
            ->method('isSetFlag')
            ->with('nebula/theme/use_tabbed_edit_layouts')
            ->willReturn(true);

        $result = $this->plugin->afterGetFormId(
            $this->createStub(Form::class),
            'cms_page_edit'
        );

        $this->assertSame('cms_page_edit_tabs', $result);
    }

    /**
     * The subject of this plugin is a Nebula form block, which a legacy admin theme never renders,
     * so this guard is defence in depth rather than a visible fix: it holds if the layout filter
     * that keeps those blocks off a legacy page ever misses a handle.
     */
    public function testLeavesTheFormIdentifierAloneWhenNebulaIsNotRendering(): void
    {
        $this->scopeConfig->expects($this->never())->method('isSetFlag');

        $plugin = new UseTabbedCmsPageEditForm($this->scopeConfig, $this->themeState(false));

        $this->assertSame(
            'cms_page_edit',
            $plugin->afterGetFormId($this->createStub(Form::class), 'cms_page_edit')
        );
    }

    private function themeState(bool $nebulaRendering): AdminThemeStateInterface
    {
        $state = $this->createStub(AdminThemeStateInterface::class);
        $state->method('isNebulaRendering')->willReturn($nebulaRendering);

        return $state;
    }
}
