<?php

declare(strict_types=1);

namespace Nebula\Component\Test\Unit\Model\Css;

use Magento\Framework\Component\ComponentRegistrar;
use Magento\Framework\Component\ComponentRegistrarInterface;
use Magento\Framework\Module\Dir\Reader as DirReader;
use Magento\Framework\Module\ModuleListInterface;
use PHPUnit\Framework\TestCase;
use Nebula\Component\Model\Css\ProjectEntryWriter;

/**
 * The entry decides what the install-built stylesheet contains: the theme's
 * own app.css first, then exactly the enabled non-core modules that have admin
 * markup, then any other registered admin theme. Real directories in a temp
 * tree; stubs for the three Magento lookups.
 */
class ProjectEntryWriterTest extends TestCase
{
    private string $root;

    protected function setUp(): void
    {
        $this->root = sys_get_temp_dir() . '/nebula-entry-' . uniqid();
        foreach (['theme/web/css/source', 'modules/Acme_Grid/view/adminhtml/templates', 'modules/Acme_Storefront/view/frontend/templates', 'modules/Magento_Backend/view/adminhtml/templates', 'themes/Acme/Nebula', 'var/nebula/css'] as $d) {
            mkdir($this->root . '/' . $d, 0777, true);
        }
        file_put_contents($this->root . '/theme/web/css/source/app.css', '@import "tailwindcss";');
    }

    protected function tearDown(): void
    {
        exec('rm -rf ' . escapeshellarg($this->root));
    }

    public function testImportsTheThemeRelativelyAndScansEnabledAdminModulesAndOtherAdminThemes(): void
    {
        $entry = $this->writer(['Acme_Grid', 'Acme_Storefront', 'Acme_Off_But_Listed', 'Magento_Backend'])
            ->compose($this->root . '/var/nebula/css', $this->root . '/theme/web/css/source/app.css');

        self::assertSame(['Acme_Grid'], $entry['modules'], 'Only an enabled module with a view/adminhtml directory; core excluded by default.');
        self::assertSame(['adminhtml/Acme/Nebula'], $entry['themes'], 'Other registered admin themes are scanned; Nebula\'s own is the import.');
        self::assertStringContainsString('@import "../../../theme/web/css/source/app.css";', $entry['content']);
        self::assertStringContainsString('@source "' . $this->root . '/modules/Acme_Grid/view/adminhtml/**/*.{phtml,php,js,xml,html}";', $entry['content']);
        self::assertStringNotContainsString('Acme_Storefront', $entry['content']);
        self::assertStringNotContainsString('Magento_Backend', $entry['content']);
    }

    public function testCoreCanBeIncludedOnRequest(): void
    {
        $entry = $this->writer(['Acme_Grid', 'Magento_Backend'])
            ->compose($this->root . '/var/nebula/css', $this->root . '/theme/web/css/source/app.css', includeCore: true);

        self::assertSame(['Acme_Grid', 'Magento_Backend'], $entry['modules']);
    }

    public function testRelativePaths(): void
    {
        self::assertSame('../../../a/b.css', ProjectEntryWriter::relative('/x/var/nebula/css', '/x/a/b.css'));
        self::assertSame('./b.css', ProjectEntryWriter::relative('/x/a', '/x/a/b.css'));
        self::assertSame('../b.css', ProjectEntryWriter::relative('/x/a/c/', '/x/a/b.css'));
    }

    /**
     * @param list<string> $enabled
     */
    private function writer(array $enabled): ProjectEntryWriter
    {
        $moduleList = $this->createStub(ModuleListInterface::class);
        $moduleList->method('getNames')->willReturn($enabled);
        $dirReader = $this->createStub(DirReader::class);
        $dirReader->method('getModuleDir')->willReturnCallback(
            fn (string $type, string $module): string => $this->root . '/modules/' . $module . '/' . $type
        );
        $registrar = $this->createStub(ComponentRegistrarInterface::class);
        $registrar->method('getPaths')->willReturnCallback(fn (string $type): array => $type === ComponentRegistrar::THEME
            ? ['adminhtml/Nebula/backend' => $this->root . '/theme', 'adminhtml/Acme/Nebula' => $this->root . '/themes/Acme/Nebula', 'frontend/Acme/Shop' => $this->root . '/themes/Acme/Nebula']
            : []);

        return new ProjectEntryWriter($moduleList, $dirReader, $registrar);
    }
}
