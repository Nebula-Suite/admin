<?php

declare(strict_types=1);

namespace Nebula\CrudGenerator\Test\Unit\Model\Output;

use PHPUnit\Framework\TestCase;
use Nebula\CrudGenerator\Model\Generator\GeneratedFile;
use Nebula\CrudGenerator\Model\Output\FileWriter;

class FileWriterTest extends TestCase
{
    private string $dir;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/crudgen_' . uniqid('', true);
        mkdir($this->dir, 0777, true);
    }

    protected function tearDown(): void
    {
        exec('rm -rf ' . escapeshellarg($this->dir));
    }

    public function testWritesFilesAndCreatesDirectories(): void
    {
        $files = [new GeneratedFile('Api/Data/PostInterface.php', "<?php\n", 'php')];
        $written = (new FileWriter())->write($files, $this->dir, false);
        self::assertFileExists($this->dir . '/Api/Data/PostInterface.php');
        self::assertCount(1, $written);
    }

    public function testRefusesOverwriteWithoutForce(): void
    {
        $files = [new GeneratedFile('etc/di.xml', '<config/>', 'xml')];
        (new FileWriter())->write($files, $this->dir, false);

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessageMatches('/etc\/di\.xml/');
        (new FileWriter())->write($files, $this->dir, false);
    }

    public function testForceOverwrites(): void
    {
        $files = [new GeneratedFile('etc/di.xml', '<config/>', 'xml')];
        (new FileWriter())->write($files, $this->dir, false);
        $written = (new FileWriter())->write([new GeneratedFile('etc/di.xml', '<config2/>', 'xml')], $this->dir, true);
        self::assertStringContainsString('config2', (string) file_get_contents($written[0]));
    }

    public function testRejectsPathTraversalInRelativePath(): void
    {
        $files = [new GeneratedFile('../evil.php', "<?php\n", 'php')];

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessageMatches('/\.\.\/evil\.php/');
        try {
            (new FileWriter())->write($files, $this->dir, false);
        } finally {
            self::assertFileDoesNotExist(dirname($this->dir) . '/evil.php');
        }
    }

    public function testRejectsNestedPathTraversalInRelativePath(): void
    {
        $files = [new GeneratedFile('a/../../evil.php', "<?php\n", 'php')];

        $this->expectException(\RuntimeException::class);
        try {
            (new FileWriter())->write($files, $this->dir, false);
        } finally {
            self::assertFileDoesNotExist(dirname(dirname($this->dir)) . '/evil.php');
        }
    }

    public function testForceRollbackRestoresOverwrittenFilesAndRemovesNewOnes(): void
    {
        // A file that already exists and will be overwritten under --force.
        file_put_contents($this->dir . '/registration.php', 'ORIGINAL CONTENTS');
        // Make a later write fail: a directory sitting where a file must go.
        mkdir($this->dir . '/etc', 0777, true);
        mkdir($this->dir . '/etc/di.xml');

        $files = [
            new GeneratedFile('registration.php', 'REGENERATED', 'php'), // overwrites the original
            new GeneratedFile('newfile.php', 'NEW', 'php'),              // brand new
            new GeneratedFile('etc/di.xml', '<config/>', 'xml'),         // write fails (target is a dir)
        ];

        try {
            @(new FileWriter())->write($files, $this->dir, true); // @ : the dir-as-target write warns by design
            self::fail('Expected the failed write to throw.');
        } catch (\RuntimeException $e) {
            self::assertStringContainsString('restored 1 overwritten file', $e->getMessage());
        }

        // The pre-existing file must be RESTORED, not deleted.
        self::assertSame('ORIGINAL CONTENTS', file_get_contents($this->dir . '/registration.php'));
        // A file this run newly created must be removed.
        self::assertFileDoesNotExist($this->dir . '/newfile.php');
    }

    public function testRollbackRemovesNewlyCreatedFilesOnFailure(): void
    {
        mkdir($this->dir . '/etc', 0777, true);
        mkdir($this->dir . '/etc/di.xml'); // makes the second write fail

        $files = [
            new GeneratedFile('a.php', 'A', 'php'),
            new GeneratedFile('etc/di.xml', '<config/>', 'xml'),
        ];

        try {
            @(new FileWriter())->write($files, $this->dir, false); // @ : the dir-as-target write warns by design
            self::fail('Expected the failed write to throw.');
        } catch (\RuntimeException $e) {
            self::assertStringContainsString('removed 1 newly-created file', $e->getMessage());
        }

        self::assertFileDoesNotExist($this->dir . '/a.php');
    }
}
