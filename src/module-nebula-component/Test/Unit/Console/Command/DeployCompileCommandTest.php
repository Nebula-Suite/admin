<?php

declare(strict_types=1);

namespace Nebula\Component\Test\Unit\Console\Command;

use Magento\Framework\App\Filesystem\DirectoryList;
use Nebula\Component\Console\Command\DeployCompileCommand;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Tester\CommandTester;

class DeployCompileCommandTest extends TestCase
{
    public function testFreshProcessesRunInOrderAndStopAtTheFirstFailure(): void
    {
        foreach ([false, true] as $failLint) {
            $root = sys_get_temp_dir() . '/nebula-deploy-test-' . bin2hex(random_bytes(6));
            mkdir($root . '/bin', 0777, true);
            $script = '<?php file_put_contents(__DIR__ . "/../steps", $argv[1] . "\n", FILE_APPEND);'
                . ($failLint ? 'if ($argv[1] === "nebula:lint") { exit(23); }' : '');
            file_put_contents($root . '/bin/magento', $script);
            $directories = $this->createStub(DirectoryList::class);
            $directories->method('getRoot')->willReturn($root);
            $tester = new CommandTester(new DeployCompileCommand($directories));
            self::assertSame($failLint ? 23 : 0, $tester->execute([]));
            self::assertSame(
                $failLint ? "setup:di:compile\nnebula:lint\n" : "setup:di:compile\nnebula:lint\nnebula:compile\n",
                file_get_contents($root . '/steps')
            );
        }
    }
}
