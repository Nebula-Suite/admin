<?php

declare(strict_types=1);

namespace Nebula\Form\Test\Unit\View;

use Magento\Framework\Escaper;
use Nebula\Form\Block\Form;
use Nebula\Form\Model\FieldNamer;
use PHPUnit\Framework\TestCase;

/**
 * A multiselect declaring `required` hands it to its model as a rule (Siteation/Nebula-Admin#416).
 *
 * Other field templates write `required` into `data-validate` on their control. A multiselect has no control
 * of its own to carry it, so the model's `validation` is the only place it can reach `validate()`.
 */
class MultiselectTemplateRulesTest extends TestCase
{
    private const TEMPLATE = __DIR__ . '/../../../view/adminhtml/templates/field/multiselect.phtml';

    public function testRequiredReachesTheModelAsARule(): void
    {
        self::assertSame(['required' => true], $this->modelConfig(['label' => 'Websites', 'required' => true])['validation']);
    }

    public function testDeclaredRulesAreKeptBesideIt(): void
    {
        self::assertSame(
            ['maxLength' => 3, 'required' => true],
            $this->modelConfig(['label' => 'Websites', 'required' => true, 'validation' => ['maxLength' => 3]])['validation']
        );
    }

    public function testAnOptionalMultiselectCarriesNoRule(): void
    {
        self::assertSame([], $this->modelConfig(['label' => 'Websites'])['validation']);
    }

    public function testAZeroDefaultIsASelection(): void
    {
        self::assertSame(['0'], $this->modelConfig(['label' => 'Store View'], '0')['value']);
    }

    /**
     * Render the template and read the config its `nebulaField_multiselect` model starts with.
     *
     * @param array<string, mixed> $field
     * @param string|list<string> $fieldValue
     * @return array<string, mixed>
     */
    private function modelConfig(array $field, string|array $fieldValue = []): array
    {
        $block = $this->createStub(Form::class);
        $block->method('getFieldOptions')->willReturn([['value' => '1', 'label' => 'Main Website']]);
        $block->method('translate')->willReturnArgument(0);
        $block->method('getFieldNamer')->willReturn(new FieldNamer());
        $block->method('getFieldPrefix')->willReturn(null);

        $escaper = $this->createStub(Escaper::class);
        $escaper->method('escapeHtml')->willReturnArgument(0);
        $escaper->method('escapeHtmlAttr')->willReturnCallback(static fn ($value) => htmlspecialchars((string) $value, ENT_QUOTES));
        $escaper->method('escapeJs')->willReturnArgument(0);

        $html = (static function (Form $block, Escaper $escaper, array $field, string|array $fieldValue): string {
            $fKey = 'website_ids';
            $fieldName = 'website_ids';
            $fieldId = 'nebula-field-website_ids';
            $isRequired = !empty($field['required']);
            $isDisabled = false;
            ob_start();
            include self::TEMPLATE;

            return (string) ob_get_clean();
        })($block, $escaper, $field, $fieldValue);

        self::assertSame(1, preg_match('/nebulaField_multiselect\((.*?)\)"/s', $html, $match), 'the model is rendered');

        return json_decode(html_entity_decode($match[1], ENT_QUOTES), true, 512, JSON_THROW_ON_ERROR);
    }
}
