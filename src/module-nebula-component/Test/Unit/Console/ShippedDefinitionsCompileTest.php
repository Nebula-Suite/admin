<?php

declare(strict_types=1);

namespace Nebula\Component\Test\Unit\Console;

use Magento\Framework\App\CacheInterface;
use Magento\Framework\App\Filesystem\DirectoryList;
use Magento\Framework\App\State;
use Magento\Framework\Filesystem\Driver\File;
use Magento\Framework\Module\Dir\Reader;
use Magento\Framework\Module\ModuleListInterface;
use Magento\Framework\Serialize\Serializer\Json;
use Nebula\Component\Console\Command\CompileCommand;
use Nebula\Component\Model\Definition\Loader;
use Nebula\Component\Model\Definition\Merger;
use Nebula\Component\Model\Definition\Resolver;
use Nebula\Component\Model\Definition\SnippetResolver;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Symfony\Component\Console\Tester\CommandTester;

/**
 * Runs `nebula:compile` over every definition this repository ships, without a Magento install.
 */
class ShippedDefinitionsCompileTest extends TestCase
{
    private string $root;

    protected function setUp(): void
    {
        $this->root = sys_get_temp_dir() . '/nebula-compile-' . bin2hex(random_bytes(6));
        mkdir($this->root);
    }

    protected function tearDown(): void
    {
        $manifest = $this->root . '/' . Resolver::COMPILED_MANIFEST_RELATIVE_PATH;
        if (is_file($manifest)) {
            unlink($manifest);
            rmdir(dirname($manifest));
            rmdir(dirname($manifest, 2));
        }
        rmdir($this->root);
    }

    public function testEveryShippedDefinitionMatchesItsSchema(): void
    {
        $modules = $this->modules();

        $moduleList = $this->createStub(ModuleListInterface::class);
        $moduleList->method('getNames')->willReturn(array_keys($modules));
        $dirReader = $this->createStub(Reader::class);
        $dirReader->method('getModuleDir')->willReturnCallback(
            static fn (string $type, string $module): string => $modules[$module]
        );
        $directoryList = $this->createStub(DirectoryList::class);
        $directoryList->method('getRoot')->willReturn($this->root);

        $logger = new NullLogger();
        $loader = new Loader($dirReader, new File(), $moduleList, $logger);
        $merger = new Merger($logger);
        $resolver = new Resolver(
            $loader,
            $merger,
            $this->createStub(CacheInterface::class),
            new Json(),
            new SnippetResolver($loader, $merger, $logger),
            $this->createStub(State::class),
            $moduleList,
            $directoryList,
            $logger
        );

        $tester = new CommandTester(
            new CompileCommand($dirReader, new File(), $moduleList, $resolver, $directoryList)
        );

        self::assertSame(0, $tester->execute([]), $tester->getDisplay());
    }

    /**
     * Every module under src/, each after the modules its module.xml puts first.
     *
     * @return array<string, string> module name => module directory
     */
    private function modules(): array
    {
        $directories = [];
        $sequences = [];
        foreach (glob(dirname(__DIR__, 4) . '/*/etc/module.xml') ?: [] as $file) {
            $module = simplexml_load_file($file)->module;
            $name = (string) $module['name'];
            $directories[$name] = dirname($file, 2);
            $sequences[$name] = [];
            foreach ($module->sequence->module ?? [] as $before) {
                $sequences[$name][] = (string) $before['name'];
            }
        }

        // Never published, and its generated CMS block grid clashes with the theme's.
        unset($directories['Nebula_CrudFixture']);

        $ordered = [];
        $add = static function (string $name) use (&$add, &$ordered, $directories, $sequences): void {
            if (isset($directories[$name]) && !isset($ordered[$name])) {
                array_map($add, $sequences[$name]);
                $ordered[$name] = $directories[$name];
            }
        };
        array_map($add, array_keys($directories));

        return $ordered;
    }
}
