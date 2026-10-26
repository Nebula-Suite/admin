<?php

declare(strict_types=1);

namespace Nebula\Component\Test\Unit\Console\Command;

use Magento\Framework\App\Area;
use Magento\Framework\App\AreaList;
use Magento\Framework\App\State;
use Nebula\Form\Block\Form;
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
 * An unregistered field type must fail nebula:lint (#349).
 *
 * The schema's pattern branch accepts any lower-case identifier, so before
 * this check a typo like "wysiwig" linted clean and silently rendered as a
 * text input. Both directions are named: the typo fails, its corrected twin
 * passes, so a fixture problem cannot make this suite pass vacuously.
 */
class LintCommandFieldTypeTest extends TestCase
{
    private string $fixtureDir;

    protected function setUp(): void
    {
        $this->fixtureDir = sys_get_temp_dir() . '/nebula-lint-' . uniqid() . '/view/adminhtml/form';
        mkdir($this->fixtureDir, 0777, true);
    }

    protected function tearDown(): void
    {
        foreach (glob($this->fixtureDir . '/*.json') ?: [] as $file) {
            unlink($file);
        }
    }

    public function testTypoFieldTypeFailsLint(): void
    {
        $file = $this->writeFixture('wysiwig');

        $tester = $this->lint($file);

        self::assertSame(1, $tester->getStatusCode(), 'An unregistered field type must fail lint, not validate clean');
        self::assertStringContainsString('unregistered field type "wysiwig"', $tester->getDisplay());
        self::assertStringContainsString('#/fieldsets/main/fields/content/type', $tester->getDisplay());
    }

    public function testBuiltInFieldTypeStillPassesLint(): void
    {
        $file = $this->writeFixture('textarea');

        $tester = $this->lint($file);

        self::assertSame(0, $tester->getStatusCode(), $tester->getDisplay());
    }

    private function writeFixture(string $fieldType): string
    {
        $file = $this->fixtureDir . '/lint_fixture_form.json';
        file_put_contents($file, json_encode([
            'id' => 'lint_fixture_form',
            'acl' => 'Magento_Backend::admin',
            'settings' => [
                'title' => 'Lint fixture',
                'backUrl' => 'admin/index/index',
                'saveUrl' => 'admin/index/index',
            ],
            'fieldsets' => [
                'main' => [
                    'label' => 'Main',
                    'position' => 10,
                    'fields' => [
                        'content' => [
                            'label' => 'Content',
                            'type' => $fieldType,
                            'position' => 10,
                        ],
                    ],
                ],
            ],
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));

        return $file;
    }

    private function areaList(): AreaList
    {
        $area = $this->createStub(Area::class);
        $area->method('load')->willReturnSelf();
        $areas = $this->createStub(AreaList::class);
        $areas->method('getArea')->willReturn($area);
        return $areas;
    }

    private function lint(string $file): CommandTester
    {
        $fileDriver = $this->createStub(FileDriver::class);
        $fileDriver->method('fileGetContents')->willReturnCallback(
            static fn (string $path): string => (string) file_get_contents($path)
        );

        $keyNameValidator = $this->createStub(KeyNameValidator::class);
        $keyNameValidator->method('violations')->willReturn([]);
        $keyNameBaseline = $this->createStub(KeyNameBaseline::class);
        $keyNameBaseline->method('filter')->willReturn([]);

        $form = $this->createStub(Form::class);
        $form->method('getFieldTemplateOverride')->willReturn('');
        $state = $this->createStub(State::class);
        $state->method('emulateAreaCode')
            ->willReturnCallback(static fn (string $area, callable $callback): mixed => $callback());

        $command = new LintCommand(
            $this->createStub(DirReader::class),
            $fileDriver,
            $this->createStub(ModuleListInterface::class),
            $this->createStub(ReferenceValidator::class),
            $keyNameValidator,
            $keyNameBaseline,
            new FieldTypeValidator($form, $state, $this->areaList())
        );

        $tester = new CommandTester($command);
        $tester->execute(['--path' => $file]);

        return $tester;
    }
}
