<?php

declare(strict_types=1);

namespace Nebula\CrudGenerator\Test\Unit\Model\Mapping;

use PHPUnit\Framework\TestCase;
use Nebula\CrudGenerator\Model\Schema\ColumnDefinition;
use Nebula\CrudGenerator\Model\Schema\TableDefinition;
use Nebula\CrudGenerator\Model\Mapping\FieldMapper;
use Nebula\CrudGenerator\Model\Mapping\GeneratorOptions;
use Nebula\CrudGenerator\Model\Mapping\PhpTypeMapper;

class FieldMapperTest extends TestCase
{
    private function table(): TableDefinition
    {
        return new TableDefinition('qoliber_blog_post', [
            'post_id'            => new ColumnDefinition('post_id', 'int', false, true),
            'title'              => new ColumnDefinition('title', 'varchar', false, false, 255),
            'store_id'           => new ColumnDefinition('store_id', 'smallint', false, false),
            'author_id'          => new ColumnDefinition('author_id', 'int', true, false),
            'is_active'          => new ColumnDefinition('is_active', 'boolean', false, false),
            'price'              => new ColumnDefinition('price', 'decimal', true, false),
            'content'            => new ColumnDefinition('content', 'text', true, false),
            'created_at'         => new ColumnDefinition('created_at', 'timestamp', false, false),
            'creation_time'      => new ColumnDefinition('creation_time', 'timestamp', false, false),
            'update_time'        => new ColumnDefinition('update_time', 'timestamp', false, false),
            'modification_time'  => new ColumnDefinition('modification_time', 'timestamp', false, false),
            'last_touched'       => new ColumnDefinition(
                'last_touched',
                'timestamp',
                false,
                false,
                null,
                'CURRENT_TIMESTAMP'
            ),
            'stamped_at'         => new ColumnDefinition(
                'stamped_at',
                'timestamp',
                false,
                false,
                null,
                null,
                null,
                true
            ),
            'metadata'           => new ColumnDefinition('metadata', 'json', true, false),
            'attachment'         => new ColumnDefinition('attachment', 'blob', true, false),
            'attachment_medium'  => new ColumnDefinition('attachment_medium', 'mediumblob', true, false),
            'attachment_long'    => new ColumnDefinition('attachment_long', 'longblob', true, false),
            'token'              => new ColumnDefinition('token', 'varbinary', true, false, 64),
        ], 'post_id', [
            ['column' => 'author_id', 'referenceTable' => 'qoliber_blog_author', 'referenceColumn' => 'author_id'],
        ]);
    }

    private function mapper(): FieldMapper
    {
        return new FieldMapper(new PhpTypeMapper());
    }

    public function testPrimaryKeyIsHiddenFormAndRangeGridColumn(): void
    {
        $m = $this->mapper()->map($this->table(), new GeneratorOptions('Vendor_Module'));
        self::assertSame('hidden', $m['post_id']->formField);
        self::assertSame('text', $m['post_id']->gridType);
        self::assertSame('range', $m['post_id']->gridFilter);
    }

    public function testNonIdentityPrimaryKeyIsEditableRequiredLockedOnEdit(): void
    {
        $table = new TableDefinition('vendor_module_country', [
            'code' => new ColumnDefinition('code', 'varchar', false, false, 3),
            'name' => new ColumnDefinition('name', 'varchar', false, false, 255),
        ], 'code');
        $m = $this->mapper()->map($table, new GeneratorOptions('Vendor_Module'));

        // A merchant-supplied PK must be an editable field (so a record can be
        // created), locked on edit (disableOnEdit) — never a bare hidden field.
        self::assertSame('text', $m['code']->formField);
        self::assertTrue($m['code']->formDisableOnEdit);
        self::assertFalse($m['code']->formReadonly);
        self::assertTrue($m['code']->inForm());
    }

    public function testVarcharNameHintIsSearchableText(): void
    {
        $m = $this->mapper()->map($this->table(), new GeneratorOptions('Vendor_Module'));
        self::assertSame('text', $m['title']->formField);
        self::assertSame('text', $m['title']->gridFilter);
        self::assertTrue($m['title']->gridSearchable);
    }

    public function testKnownForeignKeyBindsNebulaSource(): void
    {
        $m = $this->mapper()->map($this->table(), new GeneratorOptions('Vendor_Module'));
        self::assertSame('select', $m['store_id']->formField);
        self::assertSame('nebula.store.view', $m['store_id']->optionSource);
    }

    public function testGenericForeignKeyIsSelectWithNoSource(): void
    {
        $m = $this->mapper()->map($this->table(), new GeneratorOptions('Vendor_Module'));
        self::assertSame('select', $m['author_id']->formField);
        self::assertNull($m['author_id']->optionSource);
        self::assertSame('select', $m['author_id']->gridFilter);
    }

    public function testBooleanIsToggle(): void
    {
        $m = $this->mapper()->map($this->table(), new GeneratorOptions('Vendor_Module'));
        self::assertSame('toggle', $m['is_active']->formField);
    }

    public function testDecimalIsRangeText(): void
    {
        $m = $this->mapper()->map($this->table(), new GeneratorOptions('Vendor_Module'));
        self::assertSame('text', $m['price']->formField);
        self::assertSame('range', $m['price']->gridFilter);
    }

    public function testTextIsTextareaAndNotInGrid(): void
    {
        $m = $this->mapper()->map($this->table(), new GeneratorOptions('Vendor_Module'));
        self::assertSame('textarea', $m['content']->formField);
        self::assertFalse($m['content']->inGrid());
    }

    public function testTimestampCreatedAtExcludedFromFormShownInGrid(): void
    {
        $m = $this->mapper()->map($this->table(), new GeneratorOptions('Vendor_Module'));
        self::assertFalse($m['created_at']->inForm());
        self::assertSame('date', $m['created_at']->gridType);
    }

    public function testTimestampCreationTimeExcludedFromFormShownInGrid(): void
    {
        $m = $this->mapper()->map($this->table(), new GeneratorOptions('Vendor_Module'));
        self::assertFalse($m['creation_time']->inForm());
        self::assertSame('date', $m['creation_time']->gridType);
    }

    public function testTimestampUpdateTimeExcludedFromFormShownInGrid(): void
    {
        $m = $this->mapper()->map($this->table(), new GeneratorOptions('Vendor_Module'));
        self::assertFalse($m['update_time']->inForm());
        self::assertSame('date', $m['update_time']->gridType);
    }

    public function testTimestampModificationTimeExcludedFromFormShownInGrid(): void
    {
        $m = $this->mapper()->map($this->table(), new GeneratorOptions('Vendor_Module'));
        self::assertFalse($m['modification_time']->inForm());
        self::assertSame('date', $m['modification_time']->gridType);
    }

    public function testCurrentTimestampDefaultExcludedFromFormRegardlessOfName(): void
    {
        $m = $this->mapper()->map($this->table(), new GeneratorOptions('Vendor_Module'));
        self::assertFalse($m['last_touched']->inForm());
    }

    public function testOnUpdateFlagExcludesColumnFromFormRegardlessOfName(): void
    {
        $m = $this->mapper()->map($this->table(), new GeneratorOptions('Vendor_Module'));
        self::assertFalse($m['stamped_at']->inForm());
        self::assertSame('date', $m['stamped_at']->gridType);
    }

    public function testMediumblobIsExcludedFromFormAndGrid(): void
    {
        $m = $this->mapper()->map($this->table(), new GeneratorOptions('Vendor_Module'));
        self::assertFalse($m['attachment_medium']->inForm());
        self::assertFalse($m['attachment_medium']->inGrid());
    }

    public function testLongblobIsExcludedFromFormAndGrid(): void
    {
        $m = $this->mapper()->map($this->table(), new GeneratorOptions('Vendor_Module'));
        self::assertFalse($m['attachment_long']->inForm());
        self::assertFalse($m['attachment_long']->inGrid());
    }

    public function testJsonBlobAndVarbinaryAreExcludedFromFormAndGrid(): void
    {
        $m = $this->mapper()->map($this->table(), new GeneratorOptions('Vendor_Module'));
        self::assertFalse($m['metadata']->inForm());
        self::assertFalse($m['attachment']->inForm());
        self::assertFalse($m['token']->inForm());
    }

    public function testBooleanGridColumnTypeIsBoolean(): void
    {
        $m = $this->mapper()->map($this->table(), new GeneratorOptions('Vendor_Module'));
        self::assertSame('boolean', $m['is_active']->gridType);
        self::assertSame('select', $m['is_active']->gridFilter);
    }

    public function testWysiwygFlagOverridesTextarea(): void
    {
        $m = $this->mapper()->map($this->table(), new GeneratorOptions('Vendor_Module', wysiwyg: ['content']));
        self::assertSame('wysiwyg', $m['content']->formField);
    }

    public function testExcludeDropsFromGridAndForm(): void
    {
        $m = $this->mapper()->map($this->table(), new GeneratorOptions('Vendor_Module', exclude: ['price']));
        self::assertFalse($m['price']->inForm());
        self::assertFalse($m['price']->inGrid());
    }

    public function testSelectFlagForcesSourceOnPlainColumn(): void
    {
        $m = $this->mapper()->map(
            $this->table(),
            new GeneratorOptions('Vendor_Module', select: ['title' => 'Vendor\\Module\\Model\\Source\\Kind'])
        );
        self::assertSame('select', $m['title']->formField);
        self::assertSame('Vendor\\Module\\Model\\Source\\Kind', $m['title']->optionSource);
    }

    public function testReadonlyFlagMarksField(): void
    {
        $m = $this->mapper()->map($this->table(), new GeneratorOptions('Vendor_Module', readonly: ['title']));
        self::assertTrue($m['title']->formReadonly);
    }

    public function testExcludeIsStickyAgainstLaterSelectOverride(): void
    {
        $m = $this->mapper()->map(
            $this->table(),
            new GeneratorOptions(
                'Vendor_Module',
                exclude: ['title'],
                select: ['title' => 'Vendor\\Module\\Model\\Source\\Kind']
            )
        );
        self::assertFalse($m['title']->inForm());
        self::assertFalse($m['title']->inGrid());
        self::assertNull($m['title']->optionSource);
    }

    public function testGridColsRestrictsGrid(): void
    {
        $m = $this->mapper()->map($this->table(), new GeneratorOptions('Vendor_Module', gridCols: ['post_id', 'title']));
        self::assertTrue($m['post_id']->inGrid());
        self::assertTrue($m['title']->inGrid());
        self::assertFalse($m['store_id']->inGrid());
    }
}
