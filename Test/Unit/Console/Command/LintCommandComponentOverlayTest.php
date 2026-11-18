<?php

declare(strict_types=1);

namespace Nebula\Component\Test\Unit\Console\Command;

use Magento\Framework\Filesystem\Driver\File as FileDriver;
use Magento\Framework\Module\Dir\Reader as DirReader;
use Magento\Framework\Module\ModuleListInterface;
use Nebula\Component\Console\Command\LintCommand;
use Nebula\Component\Model\Component\FieldTypeValidator;
use Nebula\Component\Model\Component\KeyNameBaseline;
use Nebula\Component\Model\Component\KeyNameValidator;
use Nebula\Component\Model\Component\ReferenceValidator;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Tester\CommandTester;

/**
 * A component override stub lints as the definition the Registry merges at runtime
 * (Siteation/nebula-frontend#1346).
 *
 * A downstream module that swaps only `template` carries `name` and `template`; the
 * required `label` and `fields` come from the upstream module. Both directions are
 * named: the stub passes with its upstream enabled and fails without it, so the merge
 * cannot hide a definition that is incomplete on its own.
 */
class LintCommandComponentOverlayTest extends TestCase
{
    private string $root;

    protected function setUp(): void
    {
        $this->root = sys_get_temp_dir() . '/nebula-lint-overlay-' . uniqid();
        $this->writeComponent('Vendor_Base', [
            'name' => 'demo-card',
            'label' => 'Demo card',
            'template' => 'Vendor_Base::demo-card.phtml',
            'fields' => ['content' => new \stdClass()],
            'defaults' => new \stdClass(),
        ]);
        $this->writeComponent('Vendor_Overlay', [
            'name' => 'demo-card',
            'template' => 'Vendor_Overlay::demo-card.phtml',
        ]);
    }

    protected function tearDown(): void
    {
        foreach (['Vendor_Base', 'Vendor_Overlay'] as $module) {
            $dir = $this->root . '/' . $module . '/view/adminhtml/component';
            foreach (glob($dir . '/*.json') ?: [] as $file) {
                unlink($file);
            }
        }
    }

    public function testOverrideStubPassesOnTopOfUpstreamDefinition(): void
    {
        $tester = $this->lint(['Vendor_Base', 'Vendor_Overlay'], $this->stubPath());

        self::assertSame(0, $tester->getStatusCode(), $tester->getDisplay());
    }

    public function testFullScanPassesBaseAndStub(): void
    {
        $tester = $this->lint(['Vendor_Base', 'Vendor_Overlay']);

        self::assertSame(0, $tester->getStatusCode(), $tester->getDisplay());
        self::assertStringContainsString('All 2 Nebula definitions pass', $tester->getDisplay());
    }

    public function testStubWithoutUpstreamStillFails(): void
    {
        $tester = $this->lint(['Vendor_Overlay'], $this->stubPath());

        self::assertSame(1, $tester->getStatusCode(), 'A stub with no upstream definition must not lint clean');
        self::assertStringContainsString('The property label is required', $tester->getDisplay());
        self::assertStringContainsString('The property fields is required', $tester->getDisplay());
    }

    public function testStubLoadedBeforeItsUpstreamStillFails(): void
    {
        $tester = $this->lint(['Vendor_Overlay', 'Vendor_Base'], $this->stubPath());

        self::assertSame(1, $tester->getStatusCode(), 'Only modules loaded earlier are merged, as in the Registry');
    }

    /**
     * @param string $module
     * @param array<string, mixed> $definition
     * @return void
     */
    private function writeComponent(string $module, array $definition): void
    {
        $dir = $this->root . '/' . $module . '/view/adminhtml/component';
        mkdir($dir, 0777, true);
        file_put_contents($dir . '/demo_card.json', json_encode($definition, JSON_UNESCAPED_SLASHES));
    }

    /**
     * @return string
     */
    private function stubPath(): string
    {
        return $this->root . '/Vendor_Overlay/view/adminhtml/component/demo_card.json';
    }

    /**
     * @param list<string> $modules enabled modules in load order
     * @param string|null $path
     * @return CommandTester
     */
    private function lint(array $modules, ?string $path = null): CommandTester
    {
        $fileDriver = $this->createStub(FileDriver::class);
        $fileDriver->method('fileGetContents')->willReturnCallback(
            static fn (string $file): string => (string) file_get_contents($file)
        );
        $fileDriver->method('isExists')->willReturnCallback(static fn (string $file): bool => file_exists($file));
        $fileDriver->method('readDirectory')->willReturnCallback(
            static fn (string $dir): array => glob($dir . '/*') ?: []
        );

        $dirReader = $this->createStub(DirReader::class);
        $dirReader->method('getModuleDir')->willReturnCallback(
            fn (string $type, string $module): string => $this->root . '/' . $module
        );

        $moduleList = $this->createStub(ModuleListInterface::class);
        $moduleList->method('getNames')->willReturn($modules);

        $referenceValidator = $this->createStub(ReferenceValidator::class);
        $referenceValidator->method('validate')->willReturn([]);
        $keyNameValidator = $this->createStub(KeyNameValidator::class);
        $keyNameValidator->method('violations')->willReturn([]);
        $keyNameBaseline = $this->createStub(KeyNameBaseline::class);
        $keyNameBaseline->method('filter')->willReturn([]);
        $keyNameBaseline->method('staleEntries')->willReturn([]);

        $command = new LintCommand(
            $dirReader,
            $fileDriver,
            $moduleList,
            $referenceValidator,
            $keyNameValidator,
            $keyNameBaseline,
            $this->createStub(FieldTypeValidator::class)
        );

        $tester = new CommandTester($command);
        $tester->execute($path === null ? [] : ['--path' => $path]);

        return $tester;
    }
}
