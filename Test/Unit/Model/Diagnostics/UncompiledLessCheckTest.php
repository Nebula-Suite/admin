<?php

declare(strict_types=1);

namespace Nebula\Component\Test\Unit\Model\Diagnostics;

use Magento\Framework\Module\Dir;
use Magento\Framework\Module\Dir\Reader as DirReader;
use Magento\Framework\Module\ModuleListInterface;
use PHPUnit\Framework\TestCase;
use Nebula\Component\Model\Diagnostics\UncompiledLessCheck;
use RuntimeException;

/**
 * Real files in a temp tree, because this is filesystem behaviour and a stubbed filesystem would
 * let the test pass against an answer it invented itself.
 *
 * The cases that matter are the negative ones. A detector that fires on any `.less` would name
 * every module with a storefront stylesheet, and a warning that cries wolf gets ignored, which is
 * the same failure #186 exists to end one layer up.
 */
class UncompiledLessCheckTest extends TestCase
{
    private string $root;

    protected function setUp(): void
    {
        $this->root = sys_get_temp_dir() . '/nebula-less-check-' . uniqid();
        mkdir($this->root, 0777, true);
    }

    protected function tearDown(): void
    {
        $this->removeTree($this->root);
    }

    public function testAModuleShippingAdminLessIsNamed(): void
    {
        $this->file('Acme_Grid/view/adminhtml/web/css/source/_module.less');

        self::assertSame(
            ['Acme_Grid' => 'view/adminhtml/web/css/source/_module.less'],
            $this->check(['Acme_Grid'])->findings()
        );
    }

    public function testAModuleWithNoLessIsNotNamed(): void
    {
        $this->file('Acme_Clean/view/adminhtml/web/css/module.css');

        self::assertSame([], $this->check(['Acme_Clean'])->findings());
    }

    public function testStorefrontLessIsNotTheAdminRoute(): void
    {
        // The storefront compiles its own Less perfectly well. Naming this module would send
        // somebody to rewrite a stylesheet that works.
        $this->file('Acme_Front/view/frontend/web/css/source/_module.less');

        self::assertSame([], $this->check(['Acme_Front'])->findings());
    }

    public function testSomeOtherLessPartialIsNotTheEntry(): void
    {
        // Only `_module.less` is the entry Magento's pipeline would have compiled. A module may
        // ship any number of partials it imports itself.
        $this->file('Acme_Parts/view/adminhtml/web/css/source/_widgets.less');

        self::assertSame([], $this->check(['Acme_Parts'])->findings());
    }

    public function testADisabledModuleIsNotNamed(): void
    {
        $this->file('Acme_Off/view/adminhtml/web/css/source/_module.less');

        // The module list holds only enabled modules, so an absent name is a disabled module.
        self::assertSame([], $this->check([])->findings());
    }

    public function testAModuleTheRegistrarDoesNotKnowIsSkipped(): void
    {
        // Mid-uninstall: the list still names it, the registrar has no path for it. The check
        // must not take the install down over it.
        self::assertSame([], $this->check(['Acme_Ghost'], throwFor: 'Acme_Ghost')->findings());
    }

    public function testTheOrderIsTheModuleListsOrder(): void
    {
        $this->file('Acme_Late/view/adminhtml/web/css/source/_module.less');
        $this->file('Acme_Early/view/adminhtml/web/css/source/_module.less');

        self::assertSame(
            ['Acme_Late', 'Acme_Early'],
            array_keys($this->check(['Acme_Late', 'Acme_Early'])->findings())
        );
    }

    public function testCoreAndThirdPartyAreSeparated(): void
    {
        // The split exists because core ships admin Less almost everywhere: 12 of 14 enabled
        // modules on a real install, which would make the warning unreadable.
        $this->file('Magento_PageBuilder/view/adminhtml/web/css/source/_module.less');
        $this->file('AvS_ScopeHint/view/adminhtml/web/css/source/_module.less');

        $partition = $this->check(['Magento_PageBuilder', 'AvS_ScopeHint'])->partition();

        self::assertSame(['AvS_ScopeHint'], array_keys($partition['third_party']));
        self::assertSame(['Magento_PageBuilder'], array_keys($partition['core']));
    }

    public function testAVendorWhoseNameMerelyStartsWithMagentoIsNotCore(): void
    {
        // `Magentoisms_Thing` is a third party. Prefix-matching a vendor needs the underscore.
        $this->file('Magentoisms_Thing/view/adminhtml/web/css/source/_module.less');

        $partition = $this->check(['Magentoisms_Thing'])->partition();

        self::assertSame(['Magentoisms_Thing'], array_keys($partition['third_party']));
        self::assertSame([], $partition['core']);
    }

    public function testNothingShippingLessPartitionsToTwoEmptyLists(): void
    {
        self::assertSame(['third_party' => [], 'core' => []], $this->check([])->partition());
    }

    public function testTheEntryConstantIsTheMagentoIdiomaticPath(): void
    {
        // Spelled out rather than read from the constant: this path is Magento's, not ours, and a
        // test that only reads the constant would accept any typo in it.
        self::assertSame('adminhtml/web/css/source/_module.less', UncompiledLessCheck::LESS_ENTRY);
    }

    /**
     * @param list<string> $enabled
     */
    private function check(array $enabled, ?string $throwFor = null): UncompiledLessCheck
    {
        $list = $this->createStub(ModuleListInterface::class);
        $list->method('getNames')->willReturn($enabled);

        $reader = $this->createStub(DirReader::class);
        $reader->method('getModuleDir')->willReturnCallback(
            function (string $type, string $module) use ($throwFor): string {
                self::assertSame(Dir::MODULE_VIEW_DIR, $type);

                if ($module === $throwFor) {
                    throw new RuntimeException('no such component');
                }

                return $this->root . '/' . $module . '/view';
            }
        );

        return new UncompiledLessCheck($list, $reader);
    }

    private function file(string $relative): void
    {
        $path = $this->root . '/' . $relative;
        mkdir(dirname($path), 0777, true);
        file_put_contents($path, '.acme { color: red }');
    }

    private function removeTree(string $path): void
    {
        if (!is_dir($path)) {
            return;
        }

        foreach (scandir($path) ?: [] as $entry) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }
            $child = $path . '/' . $entry;
            is_dir($child) ? $this->removeTree($child) : unlink($child);
        }

        rmdir($path);
    }
}
