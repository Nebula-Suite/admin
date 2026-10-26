<?php

declare(strict_types=1);

namespace Nebula\Core\Test\Unit\Plugin;

use Magento\Framework\App\Area;
use Magento\Theme\Model\View\Design;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Nebula\Core\Model\Theme\AdminThemeResolver;
use Nebula\Core\Plugin\ForceAdminTheme;

class ForceAdminThemeTest extends TestCase
{
    private AdminThemeResolver&MockObject $resolver;
    private Design&MockObject $design;
    private ForceAdminTheme $plugin;

    protected function setUp(): void
    {
        $this->resolver = $this->createMock(AdminThemeResolver::class);
        $this->design = $this->createMock(Design::class);
        $this->plugin = new ForceAdminTheme($this->resolver);
    }

    public function testAnExplicitAdminhtmlCallGetsTheResolvedTheme(): void
    {
        $this->resolver->method('resolve')->willReturn('Acme/Admin');

        self::assertSame(
            ['Acme/Admin', Area::AREA_ADMINHTML],
            $this->plugin->beforeSetDesignTheme($this->design, 'Magento/backend', Area::AREA_ADMINHTML)
        );
    }

    public function testAnAreaLessCallOnAnAdminSubjectGetsTheResolvedTheme(): void
    {
        $this->design->method('getArea')->willReturn(Area::AREA_ADMINHTML);
        $this->resolver->method('resolve')->willReturn('Nebula/backend');

        self::assertSame(
            ['Nebula/backend', null],
            $this->plugin->beforeSetDesignTheme($this->design, 42, null)
        );
    }

    public function testTheFrontendIsNeverTouched(): void
    {
        $this->resolver->expects(self::never())->method('resolve');

        self::assertSame(
            [42, Area::AREA_FRONTEND],
            $this->plugin->beforeSetDesignTheme($this->design, 42, Area::AREA_FRONTEND)
        );
    }

    public function testAnAreaLessCallOnAFrontendSubjectIsNeverTouched(): void
    {
        $this->design->method('getArea')->willReturn(Area::AREA_FRONTEND);
        $this->resolver->expects(self::never())->method('resolve');

        self::assertSame(
            [42, null],
            $this->plugin->beforeSetDesignTheme($this->design, 42, null)
        );
    }
}
