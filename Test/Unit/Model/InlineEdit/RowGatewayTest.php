<?php

declare(strict_types=1);

namespace Nebula\Grid\Test\Unit\Model\InlineEdit;

use Magento\Framework\Api\AbstractSimpleObject;
use Magento\Framework\Api\DataObjectHelper;
use Magento\Framework\DataObject;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\ObjectManagerInterface;
use PHPUnit\Framework\TestCase;
use Nebula\Grid\Model\InlineEdit\RowGateway;

/**
 * The gateway's job is to make two very different entity shapes look the same to
 * {@see \Nebula\Grid\Model\InlineEdit\RowEditor}.
 *
 * The cases that matter are on the `Api\Data\*` side, because that is where the
 * merge stops being a data-bag update and becomes a sequence of setter calls —
 * and where a key with no setter would otherwise be silently turned into an EAV
 * custom attribute instead of failing.
 */
class RowGatewayTest extends TestCase
{
    private function gateway(?DataObjectHelper $helper = null): RowGateway
    {
        return new RowGateway(
            $this->createStub(ObjectManagerInterface::class),
            $helper ?? $this->createStub(DataObjectHelper::class)
        );
    }

    /** An `Api\Data\*` object: setters, `__toArray()`, and no data bag. */
    private function dataObject(): AbstractSimpleObject
    {
        return new class (['email' => 'old@example.com', 'group_id' => 1]) extends AbstractSimpleObject {
            public function getEmail(): ?string
            {
                return $this->_get('email');
            }

            public function setEmail(string $email): self
            {
                return $this->setData('email', $email);
            }

            public function getGroupId(): ?int
            {
                return $this->_get('group_id');
            }

            public function setGroupId(int $id): self
            {
                return $this->setData('group_id', $id);
            }
        };
    }

    public function testAnAbstractModelReadsThroughGetData(): void
    {
        $entity = new DataObject(['title' => 'Old', 'other' => 'keep']);

        $this->assertSame(['title' => 'Old', 'other' => 'keep'], $this->gateway()->toArray($entity));
    }

    /**
     * `getData()` does not exist on a Data object; `__toArray()` is the only way
     * in, and the drawer needs it to seed its fields.
     */
    public function testADataObjectReadsThroughToArray(): void
    {
        $values = $this->gateway()->toArray($this->dataObject());

        $this->assertSame('old@example.com', $values['email']);
        $this->assertSame(1, $values['group_id']);
    }

    public function testAnAbstractModelMergesThroughAddData(): void
    {
        $entity = new DataObject(['title' => 'Old', 'other' => 'keep']);

        $this->gateway()->merge($entity, ['title' => 'New']);

        $this->assertSame('New', $entity->getTitle());
        $this->assertSame('keep', $entity->getOther(), 'an unposted field must survive');
    }

    /**
     * The trap this guard exists for. `populateWithArray()` sends any key it has
     * no setter for to `setCustomAttribute()`, so marking the customer grid's
     * computed `name` column editable would quietly create an EAV attribute
     * called "name" rather than failing. A definition bug should say so.
     */
    public function testAKeyWithNoSetterIsRefusedRatherThanBecomingACustomAttribute(): void
    {
        $helper = $this->createMock(DataObjectHelper::class);
        $helper->expects($this->never())->method('populateWithArray');

        try {
            $this->gateway($helper)->merge($this->dataObject(), ['name' => 'Ada Lovelace']);
            $this->fail('an unsettable key must be refused');
        } catch (LocalizedException $e) {
            $this->assertStringContainsString('name', (string) $e->getMessage());
        }
    }

    public function testARefusalNamesEverySettlessKeyAtOnce(): void
    {
        $this->expectException(LocalizedException::class);

        $this->gateway()->merge($this->dataObject(), ['name' => 'x', 'billing_telephone' => 'y']);
    }

    public function testASettableKeyReachesPopulateWithArray(): void
    {
        $entity = $this->dataObject();
        $helper = $this->createMock(DataObjectHelper::class);
        $helper->expects($this->once())
            ->method('populateWithArray')
            ->with($entity, ['email' => 'new@example.com'], get_class($entity));

        $this->gateway($helper)->merge($entity, ['email' => 'new@example.com']);
    }

    public function testValueOfReadsAnAbstractModelByKey(): void
    {
        $this->assertSame('Old', $this->gateway()->valueOf(new DataObject(['title' => 'Old']), 'title'));
    }

    /** snake_case column key -> camelCase getter on the interface. */
    public function testValueOfReadsADataObjectThroughItsGetter(): void
    {
        $this->assertSame(1, $this->gateway()->valueOf($this->dataObject(), 'group_id'));
    }

    public function testValueOfFallsBackToTheArrayWhenThereIsNoGetter(): void
    {
        $entity = new class (['odd_key' => 'value']) extends AbstractSimpleObject {
        };

        $this->assertSame('value', $this->gateway()->valueOf($entity, 'odd_key'));
    }

    /**
     * @param array<string, mixed> $editable
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('routes')]
    public function testARouteIsOnlyUsableWhenItIsComplete(array $editable, bool $expected): void
    {
        $this->assertSame($expected, $this->gateway()->isUsable($editable));
    }

    /**
     * @return array<string, array{array<string, mixed>, bool}>
     */
    public static function routes(): array
    {
        return [
            'repository' => [['repository' => 'Some\Repo'], true],
            'model and resource' => [['model' => 'Some\Model', 'resource' => 'Some\Resource'], true],
            'model without resource' => [['model' => 'Some\Model'], false],
            'resource without model' => [['resource' => 'Some\Resource'], false],
            'neither' => [[], false],
        ];
    }
}
