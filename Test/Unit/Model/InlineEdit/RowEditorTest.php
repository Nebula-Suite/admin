<?php

declare(strict_types=1);

namespace Nebula\Grid\Test\Unit\Model\InlineEdit;

use Magento\Framework\DataObject;
use Magento\Framework\Exception\LocalizedException;
use Magento\Store\Api\Data\StoreInterface;
use Magento\Store\Model\StoreManagerInterface;
use Nebula\Grid\Model\InlineEdit\DefaultScopeRunner;
use Nebula\Grid\Model\InlineEdit\RowGateway;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Nebula\Component\Api\V1\DefinitionResolverInterface;
use Nebula\Component\Model\Authorization\DefinitionAccessControl;
use Nebula\Component\Model\OptionSourceResolver;
use Nebula\Grid\Model\InlineEdit\RowEditor;
use Nebula\Grid\Model\InlineEdit\RowEditorException;

/**
 * The rules an inline save has to hold, tested without a request.
 *
 * The one that matters most is the merge: an inline edit posts a few columns and
 * the entity carries dozens, so anything other than a partial merge silently
 * blanks whatever was not on screen. That is D20's failure re-run through a
 * different door, and it is asserted here rather than trusted.
 */
class RowEditorTest extends TestCase
{
    private const DEFINITION = [
        'id' => 'cms_block_listing',
        'acl' => 'Magento_Cms::block',
        'editable' => [
            'repository' => 'Cms\BlockRepository',
            'identifierField' => 'block_id',
            'acl' => 'Magento_Cms::save',
        ],
        'columns' => [
            'block_id' => ['label' => 'ID', 'type' => 'text', 'position' => 10],
            'title' => ['label' => 'Title', 'type' => 'text', 'position' => 20, 'editable' => true],
            'is_active' => [
                'label' => 'Active',
                'type' => 'boolean',
                'position' => 30,
                'editable' => ['required' => true],
            ],
            'creation_time' => ['label' => 'Created', 'type' => 'date', 'position' => 40],
        ],
    ];

    /** @var array<string, mixed> */
    private array $stored = [];

    /** @var list<string> */
    private array $warnings = [];

    private object $repository;

    /** @var list<int> */
    private array $scopeTrail = [];

    /**
     * @param array<string, mixed> $definition
     * @param array<string, mixed> $row
     */
    private function editor(
        array $definition = self::DEFINITION,
        array $row = ['block_id' => 7, 'title' => 'Old', 'identifier' => 'old-id', 'is_active' => 1],
        bool $allowed = true,
        ?\Throwable $saveThrows = null
    ): RowEditor {
        $this->stored = $row;

        $resolver = $this->createStub(DefinitionResolverInterface::class);
        $resolver->method('resolve')->willReturn($definition);

        $acl = $this->createStub(DefinitionAccessControl::class);
        $acl->method('isAllowed')->willReturn($allowed);

        $entity = new DataObject($row);

        $repository = new class ($entity, $this->stored, $saveThrows) {
            /** @param array<string, mixed> $stored */
            public function __construct(
                private DataObject $entity,
                public array $stored,
                private ?\Throwable $saveThrows
            ) {
            }

            public function getById(mixed $id): DataObject
            {
                return $this->entity;
            }

            public function save(DataObject $entity): DataObject
            {
                if ($this->saveThrows !== null) {
                    throw $this->saveThrows;
                }

                $this->stored = $entity->getData();

                return $entity;
            }
        };

        $gateway = new class ($repository) extends RowGateway {
            /** @param object $repository */
            public function __construct(private object $repository)
            {
            }

            public function isUsable(array $editable): bool
            {
                return (string) ($editable['repository'] ?? '') !== '';
            }

            public function load(array $editable, int|string $rowId): object
            {
                return $this->repository->getById($rowId);
            }

            public function save(array $editable, object $entity): void
            {
                $this->repository->save($entity);
            }

            public function merge(object $entity, array $applied): void
            {
                $entity->addData($applied);
            }

            public function valueOf(object $entity, string $key): mixed
            {
                return $entity->getDataUsingMethod($key);
            }
        };

        $logger = $this->createStub(LoggerInterface::class);
        $logger->method('warning')->willReturnCallback(
            function (string $message): void {
                $this->warnings[] = $message;
            }
        );

        $this->repository = $repository;

        $store = $this->createStub(StoreInterface::class);
        $store->method('getId')->willReturn(1);
        $storeManager = $this->createStub(StoreManagerInterface::class);
        $storeManager->method('getStore')->willReturn($store);
        $storeManager->method('setCurrentStore')->willReturnCallback(
            function (mixed $id): void {
                $this->scopeTrail[] = (int) $id;
            }
        );

        return new RowEditor(
            $resolver,
            $acl,
            $gateway,
            $this->createStub(OptionSourceResolver::class),
            new DefaultScopeRunner($storeManager),
            $logger
        );
    }

    public function testAnEditedColumnIsWritten(): void
    {
        $values = $this->editor()->apply('cms_block_listing', '7', ['title' => 'New']);

        $this->assertSame('New', $this->repository->stored['title']);
        $this->assertSame('New', $values['title']);
    }

    /**
     * The whole reason this uses `addData` and not `setData`. An inline edit
     * posts the columns on screen; the entity carries everything else, and a
     * wholesale set would blank it with no error anywhere.
     */
    public function testColumnsThatWereNotPostedAreLeftAlone(): void
    {
        $this->editor()->apply('cms_block_listing', '7', ['title' => 'New']);

        $this->assertSame('old-id', $this->repository->stored['identifier']);
        $this->assertSame(1, $this->repository->stored['is_active']);
    }

    public function testAColumnThatIsNotEditableIsDroppedAndLogged(): void
    {
        $this->editor()->apply('cms_block_listing', '7', [
            'title' => 'New',
            'creation_time' => '1999-01-01',
        ]);

        $this->assertArrayNotHasKey('creation_time', $this->repository->stored);
        $this->assertNotEmpty($this->warnings, 'a rejected key must be logged, not silently dropped');
        $this->assertStringContainsString('creation_time', $this->warnings[0]);
    }

    /**
     * A key nobody declared is the tampering case; it must not reach the entity
     * even though the column does not exist at all.
     */
    public function testAnUndeclaredColumnIsDropped(): void
    {
        $this->editor()->apply('cms_block_listing', '7', ['title' => 'New', 'is_admin' => '1']);

        $this->assertArrayNotHasKey('is_admin', $this->repository->stored);
    }

    /**
     * Even a definition that mistakenly marks its identifier editable cannot
     * move a row: the id is what the row was *found* by, so writing it would
     * mean the save lands on one record and the response describes another.
     */
    public function testTheIdentifierColumnIsNeverWritable(): void
    {
        $definition = self::DEFINITION;
        $definition['columns']['block_id']['editable'] = true;

        $this->editor($definition)->apply('cms_block_listing', '7', [
            'block_id' => '99',
            'title' => 'New',
        ]);

        $this->assertSame(7, $this->repository->stored['block_id'], 'the row id must not move');
        $this->assertSame('New', $this->repository->stored['title'], 'the rest of the edit still applies');
    }

    /**
     * And on its own it is not "a save with no changes" but a refusal, so a
     * request that only carries an id never reaches the repository at all.
     */
    public function testAnIdentifierOnlyPostIsRefused(): void
    {
        $this->expectException(RowEditorException::class);

        $this->editor()->apply('cms_block_listing', '7', ['block_id' => '99']);
    }

    public function testAnUnauthorizedWriteIsRefused(): void
    {
        $this->expectException(RowEditorException::class);

        $this->editor(allowed: false)->apply('cms_block_listing', '7', ['title' => 'New']);
    }

    public function testAGridWithNoEditableBlockIsRefused(): void
    {
        $definition = self::DEFINITION;
        unset($definition['editable']);

        $this->expectException(RowEditorException::class);

        $this->editor($definition)->apply('cms_block_listing', '7', ['title' => 'New']);
    }

    /**
     * Fails closed exactly like DefinitionAccessControl does: an `editable`
     * block that forgot its write acl must not inherit the read one.
     */
    public function testAMissingWriteAclIsRefused(): void
    {
        $definition = self::DEFINITION;
        unset($definition['editable']['acl']);

        $this->expectException(RowEditorException::class);

        $this->editor($definition)->apply('cms_block_listing', '7', ['title' => 'New']);
    }

    public function testARequiredColumnRejectsAnEmptyValue(): void
    {
        try {
            $this->editor()->apply('cms_block_listing', '7', ['is_active' => '']);
            $this->fail('an empty required value should not reach the repository');
        } catch (RowEditorException $e) {
            $this->assertArrayHasKey('is_active', $e->getFieldErrors());
        }

        $this->assertSame(1, $this->repository->stored['is_active'], 'nothing may be written');
    }

    public function testMaxLengthIsEnforced(): void
    {
        $definition = self::DEFINITION;
        $definition['columns']['title']['editable'] = ['maxLength' => 3];

        $this->expectException(RowEditorException::class);

        $this->editor($definition)->apply('cms_block_listing', '7', ['title' => 'far too long']);
    }

    public function testNothingToApplyIsRefusedRatherThanSavedAsANoOp(): void
    {
        $this->expectException(RowEditorException::class);

        $this->editor()->apply('cms_block_listing', '7', ['creation_time' => 'x']);
    }

    /**
     * The repository is the validator for everything past required/maxLength —
     * identifier uniqueness, required attributes. Its message is the field
     * error, not a generic failure.
     */
    public function testARepositoryRejectionBecomesAReadableError(): void
    {
        $editor = $this->editor(saveThrows: new LocalizedException(__('Identifier already exists.')));

        try {
            $editor->apply('cms_block_listing', '7', ['title' => 'New']);
            $this->fail('a repository rejection must surface');
        } catch (RowEditorException $e) {
            $this->assertStringContainsString('Identifier already exists.', $e->getMessage());
        }
    }

    /**
     * The response carries what the database now holds, not what the client
     * sent, so a value the repository normalised shows up immediately.
     */
    public function testTheValuesReturnedAreReReadAfterTheSave(): void
    {
        $definition = self::DEFINITION;
        $editor = $this->editor($definition);

        $values = $editor->apply('cms_block_listing', '7', ['title' => '  Trimmed by core  ']);

        $this->assertArrayHasKey('title', $values);
        $this->assertArrayHasKey('is_active', $values, 'every editable column comes back, not only the changed one');
        $this->assertArrayNotHasKey('creation_time', $values, 'read-only columns are not part of the edit surface');
    }

    /**
     * Measured on the product grid: without this, renaming a product wrote a
     * store-1 override and left store 0 (what the grid displays) untouched —
     * a 200, a success toast, and the old value still on screen. The write has
     * to land in the scope the grid is showing, and the previous scope has to
     * be put back so nothing else in the request inherits it.
     */
    public function testTheWriteHappensInTheDefaultScopeAndTheScopeIsRestored(): void
    {
        $this->editor()->apply('cms_block_listing', '7', ['title' => 'New']);

        $this->assertSame([0, 1], $this->scopeTrail);
    }

    /**
     * A quick-edit drawer shows fields that are not grid columns. They are
     * declared, just not as columns, so they must survive the whitelist —
     * otherwise every one is dropped and logged as though it were tampering.
     */
    public function testADeclaredExtraFieldIsWritable(): void
    {
        $definition = self::DEFINITION;
        $definition['editable']['extraFields'] = ['content' => ['type' => 'wysiwyg', 'label' => 'Content']];

        $this->editor($definition)->apply('cms_block_listing', '7', ['content' => '<p>Body</p>']);

        $this->assertSame('<p>Body</p>', $this->repository->stored['content']);
        $this->assertSame([], $this->warnings, 'a declared field must not be logged as rejected');
    }

    public function testAnExtraFieldStillHonoursItsRules(): void
    {
        $definition = self::DEFINITION;
        $definition['editable']['extraFields'] = [
            'content' => ['type' => 'textarea', 'required' => true],
        ];

        $this->expectException(RowEditorException::class);

        $this->editor($definition)->apply('cms_block_listing', '7', ['content' => '   ']);
    }

    /**
     * Declaring extras must not turn the whitelist off for everything else.
     */
    public function testAnUndeclaredFieldIsStillDroppedWhenExtrasExist(): void
    {
        $definition = self::DEFINITION;
        $definition['editable']['extraFields'] = ['content' => ['type' => 'wysiwyg']];

        $this->editor($definition)->apply('cms_block_listing', '7', [
            'content' => 'ok',
            'is_admin' => '1',
        ]);

        $this->assertArrayNotHasKey('is_admin', $this->repository->stored);
    }

    /**
     * A grid must name a route to its entity. Failing here rather than mid-save
     * means the drawer never opens on a row it could not have written anyway.
     */
    public function testAGridWithNoRepositoryOrModelIsRefused(): void
    {
        $definition = self::DEFINITION;
        unset($definition['editable']['repository']);

        $this->expectException(RowEditorException::class);

        $this->editor($definition)->apply('cms_block_listing', '7', ['title' => 'New']);
    }
}
