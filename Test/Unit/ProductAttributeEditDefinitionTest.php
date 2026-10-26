<?php

declare(strict_types=1);

namespace Nebula\Theme\Test\Unit;

use Magento\Eav\Model\Entity\Attribute;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 * What the product attribute form posts, measured against what core's attribute Save controller reads.
 */
class ProductAttributeEditDefinitionTest extends TestCase
{
    /** The input types core's attribute script enables layered navigation for (Swatches' `selectFields`). */
    private const FILTERABLE_TYPES = ['boolean', 'select', 'multiselect', 'price', 'swatch_text', 'swatch_visual'];

    /** Every input type the form can hold: the creatable ones and those of system attributes. */
    private const INPUT_TYPES = [
        'text', 'textarea', 'texteditor', 'date', 'datetime', 'boolean', 'multiselect', 'select', 'price',
        'media_image', 'weight', 'image', 'gallery', 'swatch_visual', 'swatch_text',
    ];

    /**
     * A saved attribute's input type must not be posted.
     *
     * The form shows the presentation type (`swatch_visual`, `texteditor`), not the stored one. Core's
     * Save falls back to the stored `frontend_input` only when none is posted, and the Swatches save
     * plugin rewrites a posted type into the swatch settings, so posting it back is how a swatch
     * attribute turns into a dropdown. `disableOnEdit` withholds it, `readonlyOnEdit` would post it.
     */
    public function testASavedAttributeNeverPostsItsInputType(): void
    {
        $field = $this->fields()['frontend_input'] ?? null;

        self::assertIsArray($field, 'frontend_input is on the form, for new attributes');
        self::assertTrue($field['disableOnEdit'] ?? false);
        self::assertArrayNotHasKey('readonlyOnEdit', $field);
        self::assertArrayNotHasKey('disabledWhen', $field);
    }

    /**
     * Core's Save resets both flags to 0 when absent (`Attribute/Save.php:255`), so a form without them
     * took every attribute out of layered navigation on save.
     */
    public function testLayeredNavigationIsOnTheFormForTheTypesCoreEnablesItFor(): void
    {
        $fields = $this->fields();

        foreach (['is_filterable', 'is_filterable_in_search'] as $code) {
            self::assertArrayHasKey($code, $fields);
            self::assertSame(
                ['field' => 'frontend_input', 'notIn' => self::FILTERABLE_TYPES],
                $fields[$code]['disabledWhen'] ?? null,
                $code . ' is disabled, and so not posted, for every other type, as core disables it'
            );
        }
        self::assertSame(['0', '1', '2'], array_column($fields['is_filterable']['options'], 'value'));
        self::assertSame(['field' => 'is_filterable', 'equals' => '0'], $fields['position']['disabledWhen'] ?? null);
    }

    /**
     * Core's FrontTabPlugin offers the weights of its Weight source and shows the field only while
     * Use in Search is on.
     */
    public function testSearchWeightOffersCoreWeightsWhileUseInSearchIsOn(): void
    {
        $field = $this->fields()['search_weight'] ?? null;

        self::assertIsArray($field);
        self::assertSame(
            (new \Magento\CatalogSearch\Model\Source\Weight())->getValues(),
            array_column($field['options'], 'value')
        );
        self::assertSame(['field' => 'is_searchable', 'equals' => '0', 'hide' => true], $field['disabledWhen'] ?? null);
    }

    /**
     * Core reads `default_value` from one request param per input type and writes it even when that param
     * is absent (`Attribute/Save.php:257-260`), so a form without them nulled every default on save.
     * The field for each type is read from core's own mapping, not restated.
     */
    public function testEachInputTypeShowsExactlyTheDefaultValueFieldCoreReads(): void
    {
        $core = (new ReflectionClass(Attribute::class))->newInstanceWithoutConstructor();
        $fields = $this->fields();
        $defaults = array_filter($fields, static fn (string $code) => str_starts_with($code, 'default_value_'), ARRAY_FILTER_USE_KEY);

        foreach (self::INPUT_TYPES as $type) {
            $expected = $core->getDefaultValueByInput($type === 'texteditor' ? 'textarea' : $type) ?: null;
            $shown = array_keys(array_filter(
                $defaults,
                static fn (array $field) => in_array($type, $field['disabledWhen']['notIn'] ?? [], true)
            ));

            self::assertSame($expected === null ? [] : [$expected], $shown, 'default value field for ' . $type);
        }

        // Timezone::date() reads the SHORT pattern; the medium default falls back to UTC and drifts.
        self::assertSame('short', $fields['default_value_datetime']['postFormat'] ?? null);

        foreach ($defaults as $code => $field) {
            self::assertSame('frontend_input', $field['disabledWhen']['field'] ?? null, $code);
            self::assertTrue($field['disabledWhen']['hide'] ?? false, $code . ' is hidden for other types, as in core');
        }
    }

    /**
     * Swatches' EavAttribute plugin folds these into `additional_data` from the request, and core's form shows
     * the preview setting for both swatch types and the product-image fallback for visual swatches only
     * (Swatches `product-attributes.js`, `bindAttributeInputType`).
     */
    public function testTheSwatchSettingsShowForTheSwatchTypesCoreShowsThemFor(): void
    {
        $fields = $this->fields();

        self::assertSame(
            ['field' => 'frontend_input', 'notIn' => ['swatch_visual', 'swatch_text'], 'hide' => true],
            $fields['update_product_preview_image']['disabledWhen'] ?? null
        );
        self::assertSame(
            ['field' => 'frontend_input', 'notIn' => ['swatch_visual'], 'hide' => true],
            $fields['use_product_image_for_swatch']['disabledWhen'] ?? null
        );
    }

    /**
     * Every field of every fieldset, keyed by name.
     *
     * @return array<string, array<string, mixed>>
     */
    private function fields(): array
    {
        $definition = json_decode(
            (string) file_get_contents(__DIR__ . '/../../view/adminhtml/form/product_attribute_edit.json'),
            true,
            512,
            JSON_THROW_ON_ERROR
        );

        $fields = [];
        foreach ($definition['fieldsets'] as $fieldset) {
            $fields += $fieldset['fields'] ?? [];
        }

        return $fields;
    }
}
