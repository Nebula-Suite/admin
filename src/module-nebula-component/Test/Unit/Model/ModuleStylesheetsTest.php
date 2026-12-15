<?php

declare(strict_types=1);

namespace Nebula\Component\Test\Unit\Model;

use Magento\Framework\Module\Dir\Reader as DirReader;
use Magento\Framework\Module\ModuleListInterface;
use PHPUnit\Framework\TestCase;
use Nebula\Component\Model\ModuleStylesheets;

/**
 * Real files in a temp tree; the module list and the dir reader are the only
 * stubs. The contract is small: the file at the conventional path, for
 * enabled modules, in module order, once per request.
 *
 * The path is asserted against `ModuleStylesheets::FILE` in one case and spelled
 * out literally everywhere else, deliberately. A test that only ever reads the
 * constant agrees with whatever the constant says, so it would have accepted the
 * 2026-09-19 rename from `css/nebula.css` to `css/module.css` in silence — and
 * this file IS the published contract for third-party modules, so the literal is
 * the point. One case names the constant so the two cannot drift apart unnoticed.
 */
class ModuleStylesheetsTest extends TestCase
{
    private string $root;

    protected function setUp(): void
    {
        $this->root = sys_get_temp_dir() . '/nebula-module-css-' . uniqid();
        mkdir($this->root, 0777, true);
    }

    protected function tearDown(): void
    {
        $this->removeTree($this->root);
    }

    public function testFindsTheConventionalFileForEnabledModulesInModuleOrder(): void
    {
        $this->file('Acme_Grid/view/adminhtml/web/css/module.css');
        $this->file('Acme_Other/view/adminhtml/web/css/other.css');          // wrong name
        $this->file('Acme_Front/view/frontend/web/css/module.css');          // wrong area
        $this->file('Acme_Late/view/adminhtml/web/css/module.css');

        $finder = $this->finder(['Acme_Late', 'Acme_Grid', 'Acme_Other', 'Acme_Front']);

        self::assertSame(['Acme_Late::css/module.css', 'Acme_Grid::css/module.css'], $finder->ids());
    }

    public function testADisabledModuleIsNotLoadedEvenIfTheFileExists(): void
    {
        $this->file('Acme_Off/view/adminhtml/web/css/module.css');

        self::assertSame([], $this->finder([])->ids());
    }

    public function testAModuleTheRegistrarDoesNotKnowIsSkipped(): void
    {
        $moduleList = $this->createStub(ModuleListInterface::class);
        $moduleList->method('getNames')->willReturn(['Acme_Gone']);
        $dirReader = $this->createStub(DirReader::class);
        $dirReader->method('getModuleDir')->willThrowException(new \InvalidArgumentException('Module "Acme_Gone" is not correctly registered.'));

        self::assertSame([], (new ModuleStylesheets($moduleList, $dirReader))->ids());
    }

    public function testTheWalkHappensOncePerInstance(): void
    {
        $this->file('Acme_Grid/view/adminhtml/web/css/module.css');
        $moduleList = $this->createMock(ModuleListInterface::class);
        $moduleList->expects(self::once())->method('getNames')->willReturn(['Acme_Grid']);
        $finder = new ModuleStylesheets($moduleList, $this->dirReader());

        $finder->ids();
        self::assertSame(['Acme_Grid::css/module.css'], $finder->ids());
    }

    /**
     * @param list<string> $enabled
     */
    private function finder(array $enabled): ModuleStylesheets
    {
        $moduleList = $this->createStub(ModuleListInterface::class);
        $moduleList->method('getNames')->willReturn($enabled);

        return new ModuleStylesheets($moduleList, $this->dirReader());
    }

    private function dirReader(): DirReader
    {
        $dirReader = $this->createStub(DirReader::class);
        $dirReader->method('getModuleDir')->willReturnCallback(
            fn (string $type, string $module): string => $this->root . '/' . $module . '/' . $type
        );

        return $dirReader;
    }

    public function testTheConventionalPathIsTheStorefrontsName(): void
    {
        // Mirrors nft-core's view/frontend/web/css/module.css. Changing either without the other
        // gives a vendor two contracts to learn, which is what #186 set out to end.
        self::assertSame('css/module.css', ModuleStylesheets::FILE);
    }

    public function testTheLiteralPathInTheseCasesIsTheConstant(): void
    {
        $this->file('Acme_Pinned/view/adminhtml/web/' . ModuleStylesheets::FILE);
        $finder = $this->finder(['Acme_Pinned']);

        self::assertSame(['Acme_Pinned::css/module.css'], $finder->ids());
    }

    private function file(string $relative): void
    {
        $path = $this->root . '/' . $relative;
        if (!is_dir(dirname($path))) {
            mkdir(dirname($path), 0777, true);
        }
        file_put_contents($path, '.acme{color:red}');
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
}
