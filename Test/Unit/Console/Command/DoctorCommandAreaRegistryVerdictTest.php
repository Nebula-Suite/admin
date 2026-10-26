<?php

declare(strict_types=1);

namespace Nebula\Component\Test\Unit\Console\Command;

use Magento\Framework\App\Cache\TypeListInterface as CacheTypeListInterface;
use Magento\Framework\App\Filesystem\DirectoryList;
use Magento\Framework\App\State;
use Magento\Framework\Filesystem\Driver\File as FileDriver;
use Magento\Framework\Module\Dir\Reader as DirReader;
use Magento\Framework\Module\ModuleListInterface;
use PHPUnit\Framework\TestCase;
use Nebula\Component\Api\V1\SnippetResolverInterface;
use Nebula\Component\Console\Command\DoctorCommand;
use Nebula\Component\Model\Css\ProjectStylesheet;
use Nebula\Component\Model\Diagnostics\AreaRegistryCheck;
use Nebula\Component\Model\Diagnostics\StorefrontPairingCheck;
use Nebula\Component\Model\Diagnostics\UtilityCoverageCheck;
use Nebula\Component\Model\RendererPool;
use Symfony\Component\Console\Tester\CommandTester;

/**
 * A registry declared in an area `di.xml` fails the doctor, rather than printing in red under an
 * "OK" verdict. It did print, on this estate, while a Pro module's `etc/adminhtml/di.xml` was
 * replacing 26 option-source aliases with its own two and 33 admin screens were fataling — and the
 * command still exited 0, so the one thing that knew was also the one thing saying it was fine.
 */
class DoctorCommandAreaRegistryVerdictTest extends TestCase
{
    public function testAnAreaRegistryFailsTheCommand(): void
    {
        $tester = new CommandTester($this->doctorReporting([
            ['module' => 'Vendor_Module', 'area' => 'adminhtml', 'type' => AreaRegistryCheck::REGISTRIES[2]],
        ]));

        $this->assertSame(1, $tester->execute([]));
        $this->assertStringContainsString('Doctor: issues detected', $tester->getDisplay());
    }

    public function testACleanInstallStillPasses(): void
    {
        $tester = new CommandTester($this->doctorReporting([]));

        $this->assertSame(0, $tester->execute([]));
        $this->assertStringContainsString('Doctor: OK', $tester->getDisplay());
    }

    /**
     * @param list<array{module: string, area: string, type: string}> $findings
     */
    private function doctorReporting(array $findings): DoctorCommand
    {
        $areaRegistries = $this->createStub(AreaRegistryCheck::class);
        $areaRegistries->method('findings')->willReturn($findings);

        $pairing = $this->createStub(StorefrontPairingCheck::class);
        $pairing->method('findings')->willReturn([]);

        $utilities = $this->createStub(UtilityCoverageCheck::class);
        $utilities->method('findings')->willReturn(['modules' => []]);

        $modules = $this->createStub(ModuleListInterface::class);
        $modules->method('getNames')->willReturn([]);

        // The renderer count is taken inside an adminhtml emulation; a stub that swallows the
        // callback hands the command a null pool.
        $appState = $this->createStub(State::class);
        $appState->method('emulateAreaCode')->willReturnCallback(
            static fn (string $area, callable $callback): mixed => $callback()
        );

        $cacheTypes = $this->createStub(CacheTypeListInterface::class);
        $cacheTypes->method('getTypes')->willReturn([]);

        $directories = $this->createStub(DirectoryList::class);
        $directories->method('getRoot')->willReturn(sys_get_temp_dir());

        return new DoctorCommand(
            $this->createStub(DirReader::class),
            $this->createStub(FileDriver::class),
            $modules,
            new RendererPool([], []),
            $this->createStub(SnippetResolverInterface::class),
            $cacheTypes,
            $directories,
            $pairing,
            $utilities,
            $areaRegistries,
            $this->createStub(ProjectStylesheet::class),
            $appState
        );
    }
}
