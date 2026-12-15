<?php

declare(strict_types=1);

namespace Nebula\System\Test\Unit\Model\DataProvider;

use Magento\Framework\DataObject;
use Magento\Variable\Model\VariableFactory;
use PHPUnit\Framework\TestCase;
use Nebula\System\Model\DataProvider\VariableProvider;

/**
 * Custom variable edit.
 *
 * The form posts straight into core's save controller, which takes
 * `getPost('variable')` wholesale into `setData()`. That makes the returned key
 * set the contract: a key that should not be there is not cosmetic, it is
 * written to the row. Both value fields must also survive being empty, because
 * a variable legitimately has only one of html/plain set and blanking the other
 * is a normal edit.
 */
class VariableProviderTest extends TestCase
{
    /** @param array<string, mixed> $data */
    private function provider(array $data): VariableProvider
    {
        $variable = new class ($data) extends DataObject {
            public function getId(): mixed
            {
                return $this->_getData('variable_id');
            }

            public function load(mixed $id, mixed $field = null): self
            {
                return $this;
            }
        };

        $factory = $this->createStub(VariableFactory::class);
        $factory->method('create')->willReturn($variable);

        return new VariableProvider($factory);
    }

    public function testAVariableIsMappedOntoTheFormFields(): void
    {
        $data = $this->provider([
            'variable_id' => 4,
            'code' => 'shop_name',
            'name' => 'Shop Name',
            'html_value' => '<b>Shop</b>',
            'plain_value' => 'Shop',
        ])->getData([], ['entityId' => 4]);

        $this->assertSame(
            ['variable_id', 'code', 'name', 'html_value', 'plain_value'],
            array_keys($data),
            'core setData()s this wholesale, so the key set is the write contract'
        );
        $this->assertSame('shop_name', $data['code']);
        $this->assertSame('<b>Shop</b>', $data['html_value']);
        $this->assertSame('Shop', $data['plain_value']);
    }

    /**
     * A variable with only one of the two values set is normal. If the empty one
     * came back as anything but '' the field would render it and the next save
     * would write it back.
     */
    public function testAnUnsetValueComesBackAsAnEmptyStringNotNull(): void
    {
        $data = $this->provider(['variable_id' => 4, 'code' => 'x', 'name' => 'X', 'plain_value' => 'only'])
            ->getData([], ['entityId' => 4]);

        $this->assertSame('', $data['html_value']);
        $this->assertSame('only', $data['plain_value']);
    }

    /** No id: the create form, where the JSON `defaults` take over. */
    public function testTheCreateFormIsSeededWithNothing(): void
    {
        $this->assertSame([], $this->provider(['variable_id' => 4])->getData([], []));
    }

    public function testAMissingVariableYieldsNothing(): void
    {
        $this->assertSame([], $this->provider([])->getData([], ['entityId' => 404]));
    }

    /**
     * `use_default_value` only exists for a store-scoped variable and this route
     * cannot reach one; emitting it would post a field core reads.
     */
    public function testTheStoreScopedDefaultFlagIsNotEmitted(): void
    {
        $data = $this->provider([
            'variable_id' => 4,
            'code' => 'x',
            'name' => 'X',
            'use_default_value' => '1',
            'store_id' => 2,
        ])->getData([], ['entityId' => 4]);

        $this->assertArrayNotHasKey('use_default_value', $data);
        $this->assertArrayNotHasKey('store_id', $data);
    }
}
