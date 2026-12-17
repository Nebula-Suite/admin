<?php

declare(strict_types=1);

namespace Nebula\CrudGenerator\Test\Unit\Model\Generator;

use PHPUnit\Framework\TestCase;
use Nebula\CrudGenerator\Model\Schema\ColumnDefinition;
use Nebula\CrudGenerator\Model\Schema\TableDefinition;
use Nebula\CrudGenerator\Model\Mapping\FieldMapper;
use Nebula\CrudGenerator\Model\Mapping\GeneratorOptions;
use Nebula\CrudGenerator\Model\Mapping\PhpTypeMapper;
use Nebula\CrudGenerator\Model\Plan\CrudPlanFactory;
use Nebula\CrudGenerator\Model\Template\TemplateRenderer;
use Nebula\CrudGenerator\Model\Generator\PhpFileGenerator;

class PhpFileGeneratorTest extends TestCase
{
    private function plan()
    {
        $table = new TableDefinition('vendor_module_post', [
            'post_id'   => new ColumnDefinition('post_id', 'int', false, true),
            'title'     => new ColumnDefinition('title', 'varchar', false, false, 255),
            'content'   => new ColumnDefinition('content', 'text', true, false),
        ], 'post_id');
        $factory = new CrudPlanFactory(new FieldMapper(new PhpTypeMapper()));
        return $factory->create($table, new GeneratorOptions('Vendor_Module'));
    }

    /**
     * Builds a plan whose table has a column named "data", which collides
     * with Magento\Framework\DataObject::getData()/setData().
     */
    private function planWithReservedColumn()
    {
        $table = new TableDefinition('vendor_module_post', [
            'post_id' => new ColumnDefinition('post_id', 'int', false, true),
            'title'   => new ColumnDefinition('title', 'varchar', false, false, 255),
            'data'    => new ColumnDefinition('data', 'varchar', true, false, 255),
        ], 'post_id');
        $factory = new CrudPlanFactory(new FieldMapper(new PhpTypeMapper()));
        return $factory->create($table, new GeneratorOptions('Vendor_Module'));
    }

    private function generator(): PhpFileGenerator
    {
        return new PhpFileGenerator(new TemplateRenderer());
    }

    public function testGeneratesExpectedPaths(): void
    {
        $files = $this->generator()->generate($this->plan());
        $paths = array_map(static fn ($f) => $f->relativePath, $files);

        self::assertContains('Api/Data/PostInterface.php', $paths);
        self::assertContains('Model/PostRepository.php', $paths);
        self::assertContains('Model/ResourceModel/Post/Collection.php', $paths);
        self::assertContains('Controller/Adminhtml/Post/Save.php', $paths);
    }

    public function testControllersDeclareHttpMethodInterfaces(): void
    {
        $files = $this->generator()->generate($this->plan());

        $index = $this->fileByPath($files, 'Controller/Adminhtml/Post/Index.php')->contents;
        self::assertStringContainsString(
            'use Magento\Framework\App\Action\HttpGetActionInterface;',
            $index
        );
        self::assertStringContainsString(
            'class Index extends Action implements HttpGetActionInterface',
            $index
        );

        $save = $this->fileByPath($files, 'Controller/Adminhtml/Post/Save.php')->contents;
        self::assertStringContainsString(
            'use Magento\Framework\App\Action\HttpPostActionInterface;',
            $save
        );
        self::assertStringContainsString(
            'class Save extends Action implements HttpPostActionInterface',
            $save
        );
    }

    public function testInterfaceHasTypedAccessorsForEveryColumn(): void
    {
        $files = $this->generator()->generate($this->plan());
        $interface = $this->fileByPath($files, 'Api/Data/PostInterface.php')->contents;

        self::assertStringContainsString("public const POST_ID = 'post_id';", $interface);
        self::assertStringContainsString('public function getTitle(): ?string;', $interface);
        self::assertStringContainsString('public function setTitle(string $title): self;', $interface);
        // Nullable column -> nullable setter param.
        self::assertStringContainsString('public function setContent(?string $content): self;', $interface);
    }

    public function testEveryPhpFileHasValidSyntax(): void
    {
        foreach ($this->generator()->generate($this->plan()) as $file) {
            $base = tempnam(sys_get_temp_dir(), 'crudgen');
            $tmp = $base . '.php';
            file_put_contents($tmp, $file->contents);
            // Use PHP_BINARY (the interpreter running this test) rather than the bare
            // "php" command: on hosts where "php" resolves to a version-switcher
            // wrapper script (e.g. MageBox), the wrapper's re-entrancy guard rejects a
            // second invocation from within the already-wrapped PHPUnit process.
            $out = [];
            exec(escapeshellarg(PHP_BINARY) . ' -l ' . escapeshellarg($tmp) . ' 2>&1', $out, $code);
            if (is_file($tmp)) {
                unlink($tmp);
            }
            if (is_file($base)) {
                unlink($base);
            }
            self::assertSame(0, $code, $file->relativePath . ' failed php -l: ' . implode("\n", $out));
        }
    }

    /**
     * A column literally named "data" would generate getData(): ?string /
     * setData(string $data): self, which fatally conflicts with
     * DataObject::getData($key = '', $index = null) / setData($key, $value =
     * null) once the Model class implements the interface. The typed
     * accessor pair must be skipped for it (in both the interface and the
     * model), while the DATA key constant is still generated so the value
     * stays reachable via the inherited getData('data').
     */
    public function testReservedColumnNameSkipsTypedAccessorButKeepsConstant(): void
    {
        $files = $this->generator()->generate($this->planWithReservedColumn());

        $interface = $this->fileByPath($files, 'Api/Data/PostInterface.php')->contents;
        self::assertStringContainsString("public const DATA = 'data';", $interface);
        self::assertStringNotContainsString('getData(): ?string', $interface);
        self::assertStringNotContainsString('function setData(', $interface);

        $model = $this->fileByPath($files, 'Model/Post.php')->contents;
        self::assertStringNotContainsString('getData(): ?string', $model);
        self::assertStringNotContainsString('function setData(', $model);

        // A non-reserved column on the same plan still gets its accessor pair.
        self::assertStringContainsString('public function getTitle(): ?string;', $interface);
    }

    /**
     * Static guard: none of the generated PHP files may use PHP 8.2+-only
     * syntax. The generator promises PHP 8.1 compatible output (readonly
     * promoted constructor properties, match, str_* are all <= 8.1; readonly
     * classes, DNF types, standalone true/false/null return types, and
     * #[\Override] are 8.2+).
     */
    public function testGeneratedCodeContainsNoPhp82OnlyConstructs(): void
    {
        $files = array_merge(
            $this->generator()->generate($this->plan()),
            $this->generator()->generate($this->planWithReservedColumn())
        );

        foreach ($files as $file) {
            self::assertStringNotContainsString(
                'readonly class',
                $file->contents,
                $file->relativePath . ' uses a PHP 8.2+ readonly class'
            );
            self::assertDoesNotMatchRegularExpression(
                '/#\[\\\\?Override\]/',
                $file->contents,
                $file->relativePath . ' uses the PHP 8.3+ #[\\Override] attribute'
            );
            self::assertDoesNotMatchRegularExpression(
                '/\)\s*:\s*(\?)?(true|false|null)\s*[;{]/i',
                $file->contents,
                $file->relativePath . ' uses a PHP 8.2+ standalone true/false/null return type'
            );
            // Any DNF type look like "TypeA&TypeB" or "(A&B)|C" in a signature; the
            // generator only ever emits single types or "?Type", so a literal "&"
            // inside a parameter/return type position would indicate a regression.
            self::assertDoesNotMatchRegularExpression(
                '/function\s+\w+\([^)]*\)\s*:\s*[^\s{;]*&/',
                $file->contents,
                $file->relativePath . ' uses a PHP 8.2+ DNF (intersection) return type'
            );
            // Every "readonly" usage in generated code must be a promoted
            // constructor property ("<visibility> readonly <type> $var"), never a
            // standalone readonly property declaration outside a constructor
            // signature and never "readonly class".
            if (str_contains($file->contents, 'readonly')) {
                self::assertMatchesRegularExpression(
                    '/(public|protected|private)\s+readonly\s+/',
                    $file->contents,
                    $file->relativePath . ' uses "readonly" outside a promoted constructor property'
                );
            }
        }
    }

    /**
     * A menu title is free text (it comes straight from --menu-title) and can
     * legitimately contain an apostrophe. It is emitted into single-quoted
     * __('...') calls in the generated controllers, so it must be escaped or the
     * file will not parse. Regression guard for the "Client's Orders" case.
     */
    public function testFreeTextTitleWithApostropheProducesParseablePhp(): void
    {
        $table = new TableDefinition('vendor_module_post', [
            'post_id' => new ColumnDefinition('post_id', 'int', false, true),
            'title'   => new ColumnDefinition('title', 'varchar', false, false, 255),
        ], 'post_id');
        $factory = new CrudPlanFactory(new FieldMapper(new PhpTypeMapper()));
        $plan = $factory->create($table, new GeneratorOptions('Vendor_Module', menuTitle: "Client's Orders"));

        $index = $this->fileByPath($this->generator()->generate($plan), 'Controller/Adminhtml/Post/Index.php')
            ->contents;

        // The apostrophe is escaped inside the single-quoted literal...
        self::assertStringContainsString("__('Client\\'s Orders')", $index);

        // ...and the resulting controller actually parses.
        $tmp = tempnam(sys_get_temp_dir(), 'crudgen') . '.php';
        file_put_contents($tmp, $index);
        $out = [];
        exec(escapeshellarg(PHP_BINARY) . ' -l ' . escapeshellarg($tmp) . ' 2>&1', $out, $code);
        if (is_file($tmp)) {
            unlink($tmp);
        }
        self::assertSame(0, $code, 'Escaped title should parse: ' . implode("\n", $out));
    }

    private function fileByPath(array $files, string $path)
    {
        foreach ($files as $file) {
            if ($file->relativePath === $path) {
                return $file;
            }
        }
        self::fail('Missing generated file: ' . $path);
    }
}
