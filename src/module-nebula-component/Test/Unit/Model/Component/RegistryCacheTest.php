<?php

declare(strict_types=1);

namespace Nebula\Component\Test\Unit\Model\Component;

use Magento\Framework\App\CacheInterface;
use Magento\Framework\App\State;
use Magento\Framework\Filesystem\Driver\File as FileDriver;
use Magento\Framework\Module\Dir\Reader as DirReader;
use Magento\Framework\Module\ModuleListInterface;
use Magento\Framework\Serialize\Serializer\Json;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Nebula\Component\Model\Component\DefinitionFactory;
use Nebula\Component\Model\Component\Registry;
use Nebula\Component\Model\Definition\Resolver;

/**
 * The registry walked every enabled module and JSON-decoded every component definition on every
 * request that touched the palette, with no cache. The cost is invisible — nothing fails, the admin
 * is just slower — and it grows with the module count rather than the component count.
 *
 * Two behaviours matter here and they pull in opposite directions, which is why both are pinned:
 * default mode must not re-scan when it has an answer, and developer mode must always re-scan, or a
 * component author edits a JSON file and the palette does not change.
 */
class RegistryCacheTest extends TestCase
{
    public function testDefaultModeServesTheCachedPaletteWithoutTouchingTheFilesystem(): void
    {
        $fileDriver = $this->createMock(FileDriver::class);
        $fileDriver->expects($this->never())->method('isDirectory');

        $cache = $this->createMock(CacheInterface::class);
        $cache->method('load')->willReturn('{"hero":{"name":"hero"}}');
        $cache->expects($this->never())->method('save');

        $registry = $this->registry(State::MODE_DEFAULT, $fileDriver, $cache);

        $this->assertSame(['hero' => ['name' => 'hero']], $registry->getAll());
    }

    public function testDefaultModeCachesWhatItScannedOnAMiss(): void
    {
        $cache = $this->createMock(CacheInterface::class);
        $cache->method('load')->willReturn(false);
        $cache->expects($this->once())
            ->method('save')
            // `callback('is_string')` rather than isString() or isType('string'): the first was
            // added in PHPUnit 11 and the install ships 10, the second is deprecated in 11 and
            // later. This says the same thing on every version the estate runs on.
            ->with($this->callback('is_string'), $this->stringStartsWith('nebula_component_registry_'));

        $this->registry(State::MODE_DEFAULT, $this->emptyFilesystem(), $cache)->getAll();
    }

    /**
     * A cached palette in developer mode is a component you cannot iterate on: you edit the JSON,
     * reload, and nothing changes.
     */
    public function testDeveloperModeAlwaysRescansAndNeverCaches(): void
    {
        $cache = $this->createMock(CacheInterface::class);
        $cache->expects($this->never())->method('load');
        $cache->expects($this->never())->method('save');

        $fileDriver = $this->createMock(FileDriver::class);
        $fileDriver->expects($this->atLeastOnce())->method('isDirectory')->willReturn(false);

        $this->registry(State::MODE_DEVELOPER, $fileDriver, $cache)->getAll();
    }

    /**
     * A corrupted entry must rebuild rather than serve a broken palette: an empty component list
     * renders an editor with no components and no error, which reads as "the module is broken".
     */
    public function testACorruptedCacheEntryIsRebuiltRatherThanServed(): void
    {
        $cache = $this->createMock(CacheInterface::class);
        $cache->method('load')->willReturn('not json at all');
        $cache->expects($this->once())->method('save');

        $fileDriver = $this->createMock(FileDriver::class);
        $fileDriver->expects($this->atLeastOnce())->method('isDirectory')->willReturn(false);

        $this->registry(State::MODE_DEFAULT, $fileDriver, $cache)->getAll();
    }

    /**
     * `State::getMode()` throws before an area is set, which happens during setup and on some CLI
     * paths. Throwing there would take the palette down for a question that has a safe answer.
     */
    public function testAnUnknownModeFallsBackToCachingRatherThanFailing(): void
    {
        $state = $this->createStub(State::class);
        $state->method('getMode')->willThrowException(new \RuntimeException('area code not set'));

        $cache = $this->createMock(CacheInterface::class);
        $cache->method('load')->willReturn(false);
        $cache->expects($this->once())->method('save');

        $this->registry(State::MODE_DEFAULT, $this->emptyFilesystem(), $cache, $state)->getAll();
    }

    private function emptyFilesystem(): FileDriver
    {
        $fileDriver = $this->createStub(FileDriver::class);
        $fileDriver->method('isDirectory')->willReturn(false);

        return $fileDriver;
    }

    private function registry(
        string $mode,
        FileDriver $fileDriver,
        CacheInterface $cache,
        ?State $state = null
    ): Registry {
        if ($state === null) {
            $state = $this->createStub(State::class);
            $state->method('getMode')->willReturn($mode);
        }

        $moduleList = $this->createStub(ModuleListInterface::class);
        $moduleList->method('getNames')->willReturn(['Vendor_Module']);

        $dirReader = $this->createStub(DirReader::class);
        $dirReader->method('getModuleDir')->willReturn('/app/code/Vendor/Module');

        $resolver = $this->createStub(Resolver::class);
        $resolver->method('modulesHash')->willReturn('abc123');

        $json = new Json();

        return new Registry(
            $dirReader,
            $fileDriver,
            $moduleList,
            $this->createStub(DefinitionFactory::class),
            $this->createStub(LoggerInterface::class),
            $cache,
            $json,
            $state,
            $resolver
        );
    }
}
