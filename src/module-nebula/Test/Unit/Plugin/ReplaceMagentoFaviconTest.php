<?php

declare(strict_types=1);

namespace Nebula\Core\Test\Unit\Plugin;

use Magento\Framework\View\Page\Config\Renderer;
use PHPUnit\Framework\TestCase;
use Nebula\Core\Api\V1\AdminThemeStateInterface;
use Nebula\Core\Plugin\ReplaceMagentoFavicon;

/**
 * The admin head must carry one `rel="icon"`, and which one depends on who is rendering.
 *
 * Both directions matter and they fail differently. Letting Magento add its icons while Nebula
 * renders gives two competing `rel="icon"` tags, so the admin favicon setting applies or not by
 * document order — the defect this plugin exists for. Suppressing them while a LEGACY admin theme
 * renders is worse: nothing emits a replacement there, so the page ends up with no icon at all.
 */
final class ReplaceMagentoFaviconTest extends TestCase
{
    private function plugin(bool $nebulaRendering): ReplaceMagentoFavicon
    {
        $state = $this->createMock(AdminThemeStateInterface::class);
        $state->method('isNebulaRendering')->willReturn($nebulaRendering);

        return new ReplaceMagentoFavicon($state);
    }

    public function testMagentoAddsNoIconWhileNebulaIsRendering(): void
    {
        $called = false;
        $proceed = static function () use (&$called): void {
            $called = true;
        };

        $this->plugin(true)->aroundPrepareFavicon($this->createMock(Renderer::class), $proceed);

        self::assertFalse($called, 'Nebula emits its own icon links; Magento must not add competing ones');
    }

    public function testMagentoStillAddsItsIconUnderALegacyAdminTheme(): void
    {
        $called = false;
        $proceed = static function () use (&$called): void {
            $called = true;
        };

        $this->plugin(false)->aroundPrepareFavicon($this->createMock(Renderer::class), $proceed);

        self::assertTrue($called, 'nothing emits a replacement under a legacy theme, so the page needs Magento\'s');
    }
}
