<?php

declare(strict_types=1);

namespace Nebula\Component\Test\Unit\Model\Css;

use Magento\Framework\App\Filesystem\DirectoryList;
use Magento\Framework\Component\ComponentRegistrar;
use Magento\Framework\Component\ComponentRegistrarInterface;
use PHPUnit\Framework\TestCase;
use Nebula\Component\Model\Css\ProjectStylesheet;

class ProjectStylesheetTest extends TestCase
{
    private string $root;

    protected function setUp(): void
    {
        $this->root = sys_get_temp_dir() . '/nebula-project-css-' . uniqid();
        mkdir($this->root . '/pub/media/nebula', 0777, true);
        mkdir($this->root . '/var', 0777, true);
    }

    protected function tearDown(): void
    {
        exec('rm -rf ' . escapeshellarg($this->root));
    }

    public function testPathsAndTheLifecycleOfABuild(): void
    {
        $project = $this->project();

        self::assertSame($this->root . '/pub/media/nebula/app.css', $project->outputPath());
        self::assertSame($this->root . '/var/nebula/css/app.entry.css', $project->entryPath());
        self::assertSame($this->root . '/theme/web', $project->themeWebDir());
        self::assertFalse($project->isBuilt());
        self::assertNull($project->mtime());
        self::assertNull($project->manifest());

        file_put_contents($project->outputPath(), '.x{}');
        $project->writeManifest(['modules' => ['Acme_Grid']]);

        self::assertTrue($project->isBuilt());
        self::assertIsInt($project->mtime());
        self::assertSame(['modules' => ['Acme_Grid']], $project->manifest());

        self::assertTrue($project->remove());
        self::assertFalse($project->isBuilt());
        self::assertFileDoesNotExist($project->manifestPath());
        self::assertFalse($project->remove(), 'A second remove has nothing to do and says so.');
    }

    public function testAnUnregisteredThemeHasNoWebDir(): void
    {
        $registrar = $this->createStub(ComponentRegistrarInterface::class);
        $registrar->method('getPath')->willReturn(null);

        self::assertNull((new ProjectStylesheet($this->directoryList(), $registrar))->themeWebDir());
    }

    private function project(): ProjectStylesheet
    {
        $registrar = $this->createStub(ComponentRegistrarInterface::class);
        $registrar->method('getPath')->willReturnCallback(fn (string $type, string $name): ?string =>
            $type === ComponentRegistrar::THEME && $name === 'adminhtml/Nebula/backend' ? $this->root . '/theme' : null);

        return new ProjectStylesheet($this->directoryList(), $registrar);
    }

    private function directoryList(): DirectoryList
    {
        $dl = $this->createStub(DirectoryList::class);
        $dl->method('getPath')->willReturnCallback(fn (string $code): string => match ($code) {
            DirectoryList::MEDIA => $this->root . '/pub/media',
            DirectoryList::VAR_DIR => $this->root . '/var',
            default => $this->root,
        });

        return $dl;
    }
}
