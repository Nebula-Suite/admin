<?php

declare(strict_types=1);

namespace Nebula\Grid\Test\Unit\Model\InlineEdit;

use PHPUnit\Framework\TestCase;
use Nebula\Grid\Model\InlineEdit\QuickEditDefinitionBuilder;

/**
 * The grid-column → form-field translation the quick-edit drawer runs on.
 *
 * Pure array work, so it is tested without a request or a layout. The case that
 * earns its keep is the option shape: a grid carries options as a value => label
 * map and a form field wants a list of {value, label}, and getting that wrong
 * renders a select that posts labels instead of values.
 */
class QuickEditDefinitionBuilderTest extends TestCase
{
    private const GRID = [
        'id' => 'cms_block_listing',
        'acl' => 'Magento_Cms::block',
        'editable' => [
            'repository' => 'Magento\Cms\Api\BlockRepositoryInterface',
            'identifierField' => 'block_id',
            'acl' => 'Magento_Cms::save',
        ],
    ];

    private const COLUMNS = [
        'title' => ['label' => 'Title', 'type' => 'text'],
        'is_active' => ['label' => 'Status', 'type' => 'boolean'],
        'kind' => ['label' => 'Kind', 'renderer' => 'snippet.badge', 'filterOptions' => ['a' => 'Alpha', 'b' => 'Beta']],
    ];

    private QuickEditDefinitionBuilder $builder;

    protected function setUp(): void
    {
        $this->builder = new QuickEditDefinitionBuilder();
    }

    /**
     * @param array<string, array<string, mixed>> $editableColumns
     * @param array<string, mixed> $grid
     * @return array<string, mixed>
     */
    private function build(array $editableColumns, array $grid = self::GRID): array
    {
        return $this->builder->build($grid, $editableColumns, self::COLUMNS);
    }

    /**
     * @param array<string, mixed> $definition
     * @return array<string, array<string, mixed>>
     */
    private function fields(array $definition): array
    {
        return $definition['fieldsets']['general']['fields'];
    }

    public function testTheDataSourceCarriesTheRepositoryAndTheRowIdParam(): void
    {
        $definition = $this->build(['title' => []]);

        $this->assertSame(QuickEditDefinitionBuilder::PROVIDER_ALIAS, $definition['dataSource']['provider']);
        $this->assertSame(
            'Magento\Cms\Api\BlockRepositoryInterface',
            $definition['dataSource']['config']['repository']
        );
        $this->assertSame('row_id', $definition['dataSource']['config']['identifierParam']);
    }

    /**
     * The write resource, not the read one. Block\Form denies a definition with
     * no acl outright, and carrying the grid's read acl here would describe the
     * drawer as readable when what it needs is writable.
     */
    public function testTheDefinitionCarriesTheWriteAcl(): void
    {
        $this->assertSame('Magento_Cms::save', $this->build(['title' => []])['acl']);
    }

    public function testATextColumnBecomesATextField(): void
    {
        $field = $this->fields($this->build(['title' => []]))['title'];

        $this->assertSame('text', $field['type']);
        $this->assertSame('Title', $field['label']);
        $this->assertArrayNotHasKey('options', $field);
    }

    /**
     * The bug this test exists for: `field/select.phtml` reads a bare string
     * option's *value* from the string itself, so a value => label map renders
     * every option with its label as the value — a select that posts "Alpha"
     * where the column stores "a".
     */
    public function testAColumnOptionMapBecomesAValueLabelList(): void
    {
        $field = $this->fields($this->build(['kind' => []]))['kind'];

        $this->assertSame('select', $field['type']);
        $this->assertSame(
            [['value' => 'a', 'label' => 'Alpha'], ['value' => 'b', 'label' => 'Beta']],
            $field['options']
        );
    }

    /**
     * Editability follows "can an input be rendered", not the display type —
     * `kind` is a badge snippet and is still a select.
     */
    public function testASnippetRenderedColumnIsStillASelect(): void
    {
        $this->assertSame('select', $this->fields($this->build(['kind' => []]))['kind']['type']);
    }

    public function testABooleanColumnBecomesAYesNoSelect(): void
    {
        $field = $this->fields($this->build(['is_active' => []]))['is_active'];

        $this->assertSame('select', $field['type']);
        $this->assertSame(['1', '0'], array_column($field['options'], 'value'));
    }

    public function testAnEditConfigOverridesTheColumnOptions(): void
    {
        $field = $this->fields($this->build(['kind' => ['options' => ['x' => 'Ex']]]))['kind'];

        $this->assertSame([['value' => 'x', 'label' => 'Ex']], $field['options']);
    }

    public function testRequiredAndMaxLengthCarryOntoTheField(): void
    {
        $field = $this->fields($this->build(['title' => ['required' => true, 'maxLength' => 64]]))['title'];

        $this->assertTrue($field['required']);
        $this->assertSame(['max-length' => 64], $field['validation']);
    }

    /**
     * The drawer's reason to exist over an editable cell: fields that were never
     * columns, because a table row had nowhere to put them.
     */
    public function testExtraFieldsAreAppendedAfterTheColumns(): void
    {
        $grid = self::GRID;
        $grid['editable']['extraFields'] = ['content' => ['type' => 'wysiwyg', 'label' => 'Content']];

        $fields = $this->fields($this->build(['title' => []], $grid));

        $this->assertSame(['title', 'content'], array_keys($fields));
        $this->assertSame('wysiwyg', $fields['content']['type']);
        $this->assertGreaterThan($fields['title']['position'], $fields['content']['position']);
    }

    public function testExtraFieldKeysAreReportedForTheWhitelist(): void
    {
        $editable = self::GRID['editable'];
        $editable['extraFields'] = ['content' => ['type' => 'wysiwyg'], 'note' => ['type' => 'textarea']];

        $this->assertSame(['content', 'note'], $this->builder->extraFieldKeys($editable));
    }

    public function testAGridWithNoExtraFieldsReportsNone(): void
    {
        $this->assertSame([], $this->builder->extraFieldKeys(self::GRID['editable']));
    }

    public function testColumnsKeepTheirDeclaredOrder(): void
    {
        $fields = $this->fields($this->build(['title' => [], 'is_active' => [], 'kind' => []]));

        $this->assertSame(['title', 'is_active', 'kind'], array_keys($fields));
        $this->assertSame([10, 20, 30], array_column($fields, 'position'));
    }
}
