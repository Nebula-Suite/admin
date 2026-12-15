<?php

declare(strict_types=1);

namespace Nebula\Core\Test\Unit\Model\Theme;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\View\Design\Theme\ThemeProviderInterface;
use Magento\Framework\View\Design\ThemeInterface;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Nebula\Core\Model\Theme\AdminThemeResolver;
use Nebula\Core\Model\Theme\ThemeLineage;
use RuntimeException;

class AdminThemeResolverTest extends TestCase
{
    private ScopeConfigInterface&MockObject $scopeConfig;
    private ThemeProviderInterface&MockObject $themeProvider;
    private LoggerInterface&MockObject $logger;
    private AdminThemeResolver $resolver;

    protected function setUp(): void
    {
        $this->scopeConfig = $this->createMock(ScopeConfigInterface::class);
        $this->themeProvider = $this->createMock(ThemeProviderInterface::class);
        $this->logger = $this->createMock(LoggerInterface::class);

        $this->resolver = new AdminThemeResolver(
            $this->scopeConfig,
            new ThemeLineage($this->themeProvider),
            $this->logger
        );
    }

    public function testUnsetConfigUsesThePackagedTheme(): void
    {
        $this->scopeConfig->method('getValue')->willReturn(null);
        $this->themeProvider->expects(self::never())->method('getThemeByFullPath');

        self::assertSame('Nebula/backend', $this->resolver->resolve());
    }

    public function testThePackagedThemeIsNotLookedUp(): void
    {
        $this->scopeConfig->method('getValue')->willReturn('Nebula/backend');
        $this->themeProvider->expects(self::never())->method('getThemeByFullPath');

        self::assertSame('Nebula/backend', $this->resolver->resolve());
    }

    public function testADirectChildIsHonoured(): void
    {
        $this->scopeConfig->method('getValue')->willReturn('Acme/Admin');
        $this->themeProvider->method('getThemeByFullPath')
            ->with('adminhtml/Acme/Admin')
            ->willReturn($this->theme(7, ['adminhtml/Nebula/backend']));

        self::assertSame('Acme/Admin', $this->resolver->resolve());
    }

    public function testAGrandchildIsHonoured(): void
    {
        $this->scopeConfig->method('getValue')->willReturn('Acme/Deep');
        $this->themeProvider->method('getThemeByFullPath')
            ->willReturn($this->theme(8, ['adminhtml/Acme/Admin', 'adminhtml/Nebula/backend']));

        self::assertSame('Acme/Deep', $this->resolver->resolve());
    }

    public function testAnUnrelatedThemeIsRefusedAndLogged(): void
    {
        $this->scopeConfig->method('getValue')->willReturn('Magento/backend');
        $this->themeProvider->method('getThemeByFullPath')
            ->willReturn($this->theme(3, []));

        $this->logger->expects(self::once())->method('warning');

        self::assertSame('Nebula/backend', $this->resolver->resolve());
    }

    public function testAThemeThatIsNotInTheTableIsRefused(): void
    {
        $this->scopeConfig->method('getValue')->willReturn('Acme/Missing');
        // getThemeByFullPath() returns an unloaded model, not null, when the row is absent.
        $this->themeProvider->method('getThemeByFullPath')->willReturn($this->theme(null, []));

        $this->logger->expects(self::once())->method('warning');

        self::assertSame('Nebula/backend', $this->resolver->resolve());
    }

    public function testALoopingParentChainTerminates(): void
    {
        $this->scopeConfig->method('getValue')->willReturn('Acme/Loop');

        $a = $this->createMock(ThemeInterface::class);
        $b = $this->createMock(ThemeInterface::class);
        $a->method('getId')->willReturn(9);
        $a->method('getFullPath')->willReturn('adminhtml/Acme/Loop');
        $a->method('getParentTheme')->willReturn($b);
        $b->method('getFullPath')->willReturn('adminhtml/Acme/Other');
        $b->method('getParentTheme')->willReturn($a);

        $this->themeProvider->method('getThemeByFullPath')->willReturn($a);
        $this->logger->expects(self::once())->method('warning');

        self::assertSame('Nebula/backend', $this->resolver->resolve());
    }

    public function testAnUnreadableConfigFallsBackSilently(): void
    {
        $this->scopeConfig->method('getValue')->willThrowException(new RuntimeException('no table'));
        $this->logger->expects(self::never())->method('warning');

        self::assertSame('Nebula/backend', $this->resolver->resolve());
    }

    public function testAFailingThemeLookupFallsBackAndLogs(): void
    {
        $this->scopeConfig->method('getValue')->willReturn('Acme/Admin');
        $this->themeProvider->method('getThemeByFullPath')
            ->willThrowException(new RuntimeException('theme table missing'));

        $this->logger->expects(self::once())->method('warning');

        self::assertSame('Nebula/backend', $this->resolver->resolve());
    }

    public function testTheAnswerIsMemoised(): void
    {
        // setDesignTheme() is called more than once in some request flows and the
        // descendant check reads the theme table, so the work must happen once.
        $this->scopeConfig->expects(self::once())->method('getValue')->willReturn('Acme/Admin');
        $this->themeProvider->expects(self::once())->method('getThemeByFullPath')
            ->willReturn($this->theme(7, ['adminhtml/Nebula/backend']));

        self::assertSame('Acme/Admin', $this->resolver->resolve());
        self::assertSame('Acme/Admin', $this->resolver->resolve());
    }

    /**
     * @param array<int, string> $ancestorFullPaths walked from the theme upward
     */
    private function theme(?int $id, array $ancestorFullPaths): ThemeInterface&MockObject
    {
        $theme = $this->createMock(ThemeInterface::class);
        $theme->method('getId')->willReturn($id);

        $parent = null;
        foreach (array_reverse($ancestorFullPaths) as $fullPath) {
            $ancestor = $this->createMock(ThemeInterface::class);
            $ancestor->method('getFullPath')->willReturn($fullPath);
            $ancestor->method('getParentTheme')->willReturn($parent);
            $parent = $ancestor;
        }

        $theme->method('getParentTheme')->willReturn($parent);

        return $theme;
    }
}
