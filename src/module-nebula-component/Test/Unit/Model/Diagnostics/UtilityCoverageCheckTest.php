<?php

declare(strict_types=1);

namespace Nebula\Component\Test\Unit\Model\Diagnostics;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Component\ComponentRegistrar;
use Magento\Framework\Component\ComponentRegistrarInterface;
use Magento\Framework\Module\Dir;
use Magento\Framework\Module\Dir\Reader as DirReader;
use Magento\Framework\Module\ModuleListInterface;
use PHPUnit\Framework\TestCase;
use Nebula\Component\Model\Css\ProjectStylesheet;
use Nebula\Component\Model\Diagnostics\UtilityCoverageCheck;
use Nebula\Component\Model\Diagnostics\UtilityScanner;

/**
 * Real files in a temp tree, stubs only for the three Magento lookups that
 * say where things are. The rules under test: an unemitted utility is
 * reported with the file that uses it; a module's own stylesheet counts as
 * emitted for that module; core vendors and the legacy-only template are out
 * of scope; a configured child theme's own app.css replaces the packaged one.
 */
class UtilityCoverageCheckTest extends TestCase
{
    private string $root;

    protected function setUp(): void
    {
        $this->root = sys_get_temp_dir() . '/nebula-utility-check-' . uniqid();
        mkdir($this->root, 0777, true);
    }

    protected function tearDown(): void
    {
        $this->removeTree($this->root);
    }

    public function testReportsAUtilityTheStylesheetDoesNotEmitWithTheFileUsingIt(): void
    {
        $this->theme('Nebula/backend', '.flex{display:flex}.px-4{padding:1rem}');
        $this->module('Acme_Grid', [
            'templates/list.phtml' => '<div class="flex px-4 grid-cols-7 nebula-card">',
            'templates/other.phtml' => '<div class="grid-cols-7 mt-2">',
        ]);

        $findings = $this->check(['Acme_Grid'])->findings();

        self::assertSame(2, $findings['emitted']);
        self::assertCount(1, $findings['modules']);
        $module = $findings['modules'][0];
        self::assertSame('Acme_Grid', $module['module']);
        self::assertSame(2, $module['files']);
        self::assertSame(4, $module['used'], 'flex, px-4, grid-cols-7, mt-2 — the component class is not counted');
        self::assertSame(
            ['grid-cols-7' => ['templates/list.phtml', 'templates/other.phtml'], 'mt-2' => ['templates/other.phtml']],
            $module['missing']
        );
    }

    public function testAModulesOwnStylesheetCountsAsEmittedForThatModule(): void
    {
        $this->theme('Nebula/backend', '.flex{display:flex}');
        $this->module('Acme_Own', [
            'templates/a.phtml' => '<div class="flex grid-cols-7">',
            'web/css/module.css' => '.grid-cols-7{grid-template-columns:repeat(7,minmax(0,1fr))}',
        ]);
        $this->module('Acme_Other', ['templates/b.phtml' => '<div class="grid-cols-7">']);

        $modules = $this->check(['Acme_Own', 'Acme_Other'])->findings()['modules'];

        self::assertSame([], $modules[0]['missing'], 'Acme_Own ships the class itself.');
        self::assertSame(['grid-cols-7' => ['templates/b.phtml']], $modules[1]['missing'], 'Another module cannot lean on it.');
    }

    public function testCoreVendorsAndTheLegacyOnlyTemplateAreOutOfScope(): void
    {
        $this->theme('Nebula/backend', '.flex{display:flex}');
        $this->module('Magento_Backend', ['templates/legacy.phtml' => '<div class="grid-cols-9">']);
        $this->module('Nebula_ThemeSwitcher', [
            'templates/sidebar/theme-switcher-legacy.phtml' => '<div class="grid-cols-9">',
            'templates/sidebar/theme-switcher.phtml' => '<div class="flex">',
        ]);

        $findings = $this->check(['Magento_Backend', 'Nebula_ThemeSwitcher'])->findings();

        self::assertSame(['Nebula_ThemeSwitcher'], array_column($findings['modules'], 'module'));
        self::assertSame(1, $findings['modules'][0]['files'], 'The legacy-only template was skipped.');
        self::assertSame([], $findings['modules'][0]['missing']);
    }

    public function testAConfiguredChildThemesOwnStylesheetIsTheOracle(): void
    {
        $this->theme('Nebula/backend', '.flex{display:flex}');
        $this->theme('Acme/Nebula', '.flex{display:flex}.grid-cols-7{}');
        $this->module('Acme_Grid', ['templates/a.phtml' => '<div class="grid-cols-7">']);

        $findings = $this->check(['Acme_Grid'], configuredTheme: 'Acme/Nebula')->findings();

        self::assertStringEndsWith('Acme/Nebula/web/css/dist/app.css', (string) $findings['stylesheet']);
        self::assertSame([], $findings['modules'][0]['missing']);
    }

    public function testAConfiguredChildWithoutItsOwnBuildFallsBackToThePackagedStylesheet(): void
    {
        $this->theme('Nebula/backend', '.flex{display:flex}');
        mkdir($this->root . '/themes/Acme/Nebula', 0777, true); // registered, no css/dist
        $this->module('Acme_Grid', ['templates/a.phtml' => '<div class="grid-cols-7">']);

        $findings = $this->check(['Acme_Grid'], configuredTheme: 'Acme/Nebula')->findings();

        self::assertStringEndsWith('Nebula/backend/web/css/dist/app.css', (string) $findings['stylesheet']);
        self::assertSame(['grid-cols-7' => ['templates/a.phtml']], $findings['modules'][0]['missing']);
    }

    public function testNoStylesheetAtAllIsReportedRatherThanCountedAsAllMissing(): void
    {
        $this->module('Acme_Grid', ['templates/a.phtml' => '<div class="flex">']);

        $findings = $this->check(['Acme_Grid'])->findings();

        self::assertNull($findings['stylesheet']);
        self::assertSame(0, $findings['emitted']);
    }

    public function testTheModuleFilterKeepsOnlyTheNamedModules(): void
    {
        $this->theme('Nebula/backend', '.flex{display:flex}');
        $this->module('Acme_A', ['templates/a.phtml' => '<div class="flex">']);
        $this->module('Acme_B', ['templates/b.phtml' => '<div class="flex">']);

        $modules = $this->check(['Acme_A', 'Acme_B'])->findings(['Acme_B'])['modules'];

        self::assertSame(['Acme_B'], array_column($modules, 'module'));
    }

    /**
     * @param list<string> $enabledModules
     */
    private function check(array $enabledModules, string $configuredTheme = ''): UtilityCoverageCheck
    {
        $moduleList = $this->createStub(ModuleListInterface::class);
        $moduleList->method('getNames')->willReturn($enabledModules);

        $dirReader = $this->createStub(DirReader::class);
        $dirReader->method('getModuleDir')->willReturnCallback(
            fn (string $type, string $module): string => $this->root . '/modules/' . $module . '/' . $type
        );

        $registrar = $this->createStub(ComponentRegistrarInterface::class);
        $registrar->method('getPath')->willReturnCallback(function (string $type, string $name): ?string {
            $dir = $this->root . '/themes/' . substr($name, strlen('adminhtml/'));

            return $type === ComponentRegistrar::THEME && is_dir($dir) ? $dir : null;
        });

        $scopeConfig = $this->createStub(ScopeConfigInterface::class);
        $scopeConfig->method('getValue')->willReturn($configuredTheme);

        $project = $this->createStub(ProjectStylesheet::class);
        $project->method('isBuilt')->willReturn(false);

        return new UtilityCoverageCheck($moduleList, $dirReader, $registrar, $scopeConfig, new UtilityScanner(), $project);
    }

    private function theme(string $path, string $css): void
    {
        $dir = $this->root . '/themes/' . $path . '/web/css/dist';
        mkdir($dir, 0777, true);
        file_put_contents($dir . '/app.css', $css);
    }

    /**
     * @param array<string, string> $files relative to view/adminhtml
     */
    private function module(string $name, array $files): void
    {
        foreach ($files as $relative => $content) {
            $file = $this->root . '/modules/' . $name . '/' . Dir::MODULE_VIEW_DIR . '/adminhtml/' . $relative;
            if (!is_dir(dirname($file))) {
                mkdir(dirname($file), 0777, true);
            }
            file_put_contents($file, $content);
        }
    }

    private function removeTree(string $dir): void
    {
        if (!is_dir($dir)) {
            return;
        }
        foreach (scandir($dir) ?: [] as $entry) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }
            $path = $dir . '/' . $entry;
            is_dir($path) ? $this->removeTree($path) : unlink($path);
        }
        rmdir($dir);
    }

    public function testAnInstallBuiltStylesheetIsTheOracleWhileItExists(): void
    {
        $this->theme('Nebula/backend', '.flex{display:flex}');
        $built = $this->root . '/pub-media-app.css';
        file_put_contents($built, '.flex{display:flex}.grid-cols-7{}');
        $this->module('Acme_Grid', ['templates/a.phtml' => '<div class="grid-cols-7">']);

        $moduleList = $this->createStub(ModuleListInterface::class);
        $moduleList->method('getNames')->willReturn(['Acme_Grid']);
        $dirReader = $this->createStub(DirReader::class);
        $dirReader->method('getModuleDir')->willReturnCallback(fn (string $type, string $module): string => $this->root . '/modules/' . $module . '/' . $type);
        $registrar = $this->createStub(ComponentRegistrarInterface::class);
        $registrar->method('getPath')->willReturnCallback(fn (string $type, string $name): ?string => $this->root . '/themes/' . substr($name, strlen('adminhtml/')));
        $project = $this->createStub(ProjectStylesheet::class);
        $project->method('isBuilt')->willReturn(true);
        $project->method('outputPath')->willReturn($built);

        $findings = (new UtilityCoverageCheck($moduleList, $dirReader, $registrar, $this->createStub(ScopeConfigInterface::class), new UtilityScanner(), $project))->findings();

        self::assertSame($built, $findings['stylesheet']);
        self::assertSame([], $findings['modules'][0]['missing'], 'The built file carries the class the packaged one lacks.');
    }
}
