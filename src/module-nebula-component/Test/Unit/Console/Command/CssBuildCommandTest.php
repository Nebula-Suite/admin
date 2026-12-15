<?php

declare(strict_types=1);

namespace Nebula\Component\Test\Unit\Console\Command;

use PHPUnit\Framework\TestCase;
use Nebula\Component\Console\Command\CssBuildCommand;
use Nebula\Component\Model\Css\ProjectEntryWriter;
use Nebula\Component\Model\Css\ProjectStylesheet;
use Symfony\Component\Console\Tester\CommandTester;

/**
 * The paths that must not need Node: a theme without its node_modules says
 * how to install them and leaves the packaged stylesheet alone; --clear
 * removes the build. The successful build is exercised on an install, not
 * here — it needs Node and Tailwind.
 */
class CssBuildCommandTest extends TestCase
{
    private string $root;

    protected function setUp(): void
    {
        $this->root = sys_get_temp_dir() . '/nebula-css-build-' . uniqid();
        mkdir($this->root . '/theme/web', 0777, true);
        file_put_contents($this->root . '/theme/web/build-css.mjs', '// stub');
    }

    protected function tearDown(): void
    {
        exec('rm -rf ' . escapeshellarg($this->root));
    }

    public function testWithoutNodeModulesItExplainsAndFails(): void
    {
        $project = $this->createStub(ProjectStylesheet::class);
        $project->method('themeWebDir')->willReturn($this->root . '/theme/web');

        $tester = new CommandTester(new CssBuildCommand($project, $this->createStub(ProjectEntryWriter::class)));
        $exit = $tester->execute([]);

        self::assertSame(1, $exit);
        self::assertStringContainsString('npm ci', $tester->getDisplay());
        self::assertStringContainsString($this->root . '/theme/web', $tester->getDisplay());
        self::assertStringContainsString('packaged stylesheet keeps serving', $tester->getDisplay());
    }

    public function testAnUnregisteredThemeFailsPlainly(): void
    {
        $project = $this->createStub(ProjectStylesheet::class);
        $project->method('themeWebDir')->willReturn(null);

        $tester = new CommandTester(new CssBuildCommand($project, $this->createStub(ProjectEntryWriter::class)));

        self::assertSame(1, $tester->execute([]));
        self::assertStringContainsString('not registered', $tester->getDisplay());
    }

    public function testClearRemovesTheBuildAndReportsIt(): void
    {
        $project = $this->createMock(ProjectStylesheet::class);
        $project->expects(self::once())->method('remove')->willReturn(true);
        $project->method('outputPath')->willReturn('/srv/pub/media/nebula/app.css');

        $tester = new CommandTester(new CssBuildCommand($project, $this->createStub(ProjectEntryWriter::class)));

        self::assertSame(0, $tester->execute(['--clear' => true]));
        self::assertStringContainsString('packaged stylesheet serves again', $tester->getDisplay());
        self::assertStringContainsString('cache:clean block_html full_page', $tester->getDisplay());
    }
}
