<?php
declare(strict_types=1);

namespace Nebula\CrudGenerator\Test\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Goldens are generated from the templates, so a wrong import in a template passes the golden
 * test. This resolves every Nebula class the generator imports against the real source tree.
 */
class ImportedClassesExistTest extends TestCase
{
    private const NEBULA_ROOT = __DIR__ . '/../../..';

    /**
     * @return array<string, array{string, string}>
     */
    public static function importingFiles(): array
    {
        $dirs = [__DIR__ . '/../../templates', __DIR__ . '/_files/golden'];
        $cases = [];
        foreach ($dirs as $dir) {
            $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS));
            /** @var \SplFileInfo $file */
            foreach ($iterator as $file) {
                if (!in_array($file->getExtension(), ['tpl', 'php'], true)) {
                    continue;
                }
                $path = $file->getPathname();
                preg_match_all('/^use (Nebula\\\\[A-Za-z0-9_\\\\]+);/m', (string)file_get_contents($path), $m);
                foreach (array_unique($m[1]) as $class) {
                    $cases[substr($path, strlen(dirname(__DIR__, 2))) . ' ' . $class] = [$path, $class];
                }
            }
        }
        return $cases;
    }

    #[DataProvider('importingFiles')]
    public function testImportedNebulaClassExists(string $file, string $class): void
    {
        $relative = str_replace('\\', '/', substr($class, strlen('Nebula\\')));
        self::assertFileExists(
            self::NEBULA_ROOT . '/' . $relative . '.php',
            sprintf('%s imports %s, which does not exist', basename($file), $class)
        );
    }
}
