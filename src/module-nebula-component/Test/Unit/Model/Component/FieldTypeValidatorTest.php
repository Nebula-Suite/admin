<?php

declare(strict_types=1);

namespace Nebula\Component\Test\Unit\Model\Component;

use Magento\Framework\App\Area;
use Magento\Framework\App\AreaList;
use Magento\Framework\App\State;
use Nebula\Form\Block\Form;
use Nebula\Component\Api\V1\FieldRendererInterface;
use Nebula\Component\Model\Component\FieldTypeValidator;
use Nebula\Component\Model\RendererPool;
use PHPUnit\Framework\TestCase;

class FieldTypeValidatorTest extends TestCase
{
    private const SCHEMA = __DIR__ . '/../../../../schemas/form.schema.json';

    public function testAcceptsBuiltInAndPoolRegisteredTypesAndRejectsTheRest(): void
    {
        $renderer = $this->createStub(FieldRendererInterface::class);
        $renderer->method('getTemplate')->willReturn('Vendor_Module::field/markdown.phtml');
        $validator = $this->validator(new RendererPool(['markdown' => $renderer]));

        $errors = $validator->validate([
            'fieldsets' => [
                'main' => [
                    'fields' => [
                        'name' => ['type' => 'text'],
                        'body' => ['type' => 'markdown'],
                        'content' => ['type' => 'wysiwig'],
                    ],
                ],
            ],
        ], $this->schema());

        self::assertCount(1, $errors);
        self::assertStringContainsString('unregistered field type "wysiwig"', $errors[0]);
        self::assertStringContainsString('#/fieldsets/main/fields/content/type', $errors[0]);
    }

    public function testFindsFieldsInNestedLayoutSections(): void
    {
        $errors = ($this->validator(new RendererPool()))->validate([
            'layout' => [
                'tabs' => [
                    ['sections' => [['fields' => ['deep' => ['type' => 'wysiwig']]]]],
                ],
            ],
        ], $this->schema());

        self::assertCount(1, $errors);
        self::assertStringContainsString('"wysiwig"', $errors[0]);
    }

    public function testSkipsSnippetRenderedFieldsAndUntypedFields(): void
    {
        $errors = ($this->validator(new RendererPool()))->validate([
            'fieldsets' => [
                'main' => [
                    'fields' => [
                        'preview' => ['renderer' => 'snippet.seo_preview', 'type' => 'wysiwig'],
                        'plain' => ['label' => 'Defaults to text'],
                    ],
                ],
            ],
        ], $this->schema());

        self::assertSame([], $errors);
    }

    public function testRefusesToRunAgainstASchemaWithoutTheEnum(): void
    {
        $errors = ($this->validator(new RendererPool()))->validate(
            ['fieldsets' => []],
            json_decode('{}', false)
        );

        self::assertCount(1, $errors);
        self::assertStringContainsString('cannot check anything', $errors[0]);
    }

    public function testAcceptsLegacyTemplatesThroughTheActualFormResolver(): void
    {
        $validator = $this->validator(new RendererPool(), ['markdown' => 'Vendor_Module::field/markdown.phtml']);
        self::assertSame([], $validator->validate([
            'fields' => ['body' => ['type' => 'markdown']],
        ], $this->schema()));
    }

    public function testBuiltInFieldsDoNotInitializeTheFormProxy(): void
    {
        $form = $this->createMock(Form::class);
        $form->expects(self::never())->method('getFieldTemplateOverride');
        $state = $this->createMock(State::class);
        $state->expects(self::never())->method('emulateAreaCode');
        $validator = new FieldTypeValidator($form, $state, $this->areaList());
        self::assertSame([], $validator->validate(['fields' => ['name' => ['type' => 'text']]], $this->schema()));
    }

    public function testCustomTemplateIsResolvedUnderTheAdminArea(): void
    {
        $form = $this->createMock(Form::class);
        $form->expects(self::once())->method('getFieldTemplateOverride')
            ->with('markdown')->willReturn('Vendor_Module::field/markdown.phtml');
        $state = $this->createMock(State::class);
        $state->expects(self::once())->method('emulateAreaCode')
            ->with(Area::AREA_ADMINHTML, self::isCallable())
            ->willReturnCallback(static fn (string $area, callable $callback): mixed => $callback());
        $validator = new FieldTypeValidator($form, $state, $this->areaList());
        self::assertSame([], $validator->validate(['fields' => ['body' => ['type' => 'markdown']]], $this->schema()));
    }

    /** @param array<string, string> $legacyTemplates */
    private function validator(RendererPool $pool, array $legacyTemplates = []): FieldTypeValidator
    {
        $form = (new \ReflectionClass(Form::class))->newInstanceWithoutConstructor();
        (new \ReflectionProperty(Form::class, 'rendererPool'))->setValue($form, $pool);
        (new \ReflectionProperty(Form::class, 'fieldTemplates'))->setValue($form, $legacyTemplates);
        $state = $this->createStub(State::class);
        $state->method('emulateAreaCode')
            ->willReturnCallback(static fn (string $area, callable $callback): mixed => $callback());
        return new FieldTypeValidator($form, $state, $this->areaList());
    }

    private function areaList(): AreaList
    {
        $area = $this->createStub(Area::class);
        $area->method('load')->willReturnSelf();
        $areas = $this->createStub(AreaList::class);
        $areas->method('getArea')->willReturn($area);
        return $areas;
    }

    private function schema(): object
    {
        return json_decode((string) file_get_contents(self::SCHEMA), false);
    }
}
