<?php

declare(strict_types=1);

namespace Nebula\EmailTemplateEditor\Test\Unit\Model\Preview;

use Magento\Framework\DataObject;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Nebula\EmailTemplateEditor\Model\Preview\OverrideVarsMerger;

/**
 * @see OverrideVarsMerger
 */
class OverrideVarsMergerTest extends TestCase
{
    private OverrideVarsMerger $merger;

    protected function setUp(): void
    {
        $this->merger = new OverrideVarsMerger();
    }

    #[DataProvider('noopOverridesProvider')]
    public function testNonArrayOrEmptyOverridesReturnVarsUnchanged(mixed $overrides): void
    {
        $vars = ['store_name' => 'Demo', 'order_data' => ['x' => 1]];

        self::assertSame($vars, $this->merger->merge($vars, $overrides));
    }

    /**
     * @return array<string, array{0: mixed}>
     */
    public static function noopOverridesProvider(): array
    {
        return [
            'empty array' => [[]],
            'null' => [null],
            'string' => ['is_vip'],
            'int' => [5],
            'bool' => [true],
        ];
    }

    public function testTopLevelScalarIsSet(): void
    {
        $result = $this->merger->merge(['a' => 1], ['is_vip' => true]);

        self::assertTrue($result['is_vip']);
        self::assertSame(1, $result['a']);
    }

    public function testExistingTopLevelIsOverwritten(): void
    {
        $result = $this->merger->merge(['is_vip' => false], ['is_vip' => true]);

        self::assertTrue($result['is_vip']);
    }

    public function testSingleDotIntoExistingArrayPreservesSiblings(): void
    {
        $result = $this->merger->merge(
            ['order_data' => ['x' => 1]],
            ['order_data.is_not_virtual' => true]
        );

        self::assertTrue($result['order_data']['is_not_virtual']);
        self::assertSame(1, $result['order_data']['x'], 'existing sibling must be preserved');
    }

    public function testSingleDotIntoExistingDataObjectPreservesSiblings(): void
    {
        $vars = ['order_data' => new DataObject(['x' => 1])];

        $result = $this->merger->merge($vars, ['order_data.is_not_virtual' => true]);

        self::assertInstanceOf(DataObject::class, $result['order_data']);
        self::assertTrue($result['order_data']->getData('is_not_virtual'));
        self::assertSame(1, $result['order_data']->getData('x'), 'existing DataObject data must be preserved');
    }

    public function testSingleDotWithAbsentRootCreatesTheArray(): void
    {
        $result = $this->merger->merge([], ['order_data.flag' => true]);

        self::assertSame(['flag' => true], $result['order_data']);
    }

    public function testNonScalarValuesAreSkipped(): void
    {
        $result = $this->merger->merge([], [
            'a' => ['nested' => 1],
            'b' => new DataObject(),
            'c' => null,
        ]);

        self::assertArrayNotHasKey('a', $result);
        self::assertArrayNotHasKey('b', $result);
        self::assertArrayNotHasKey('c', $result);
    }

    public function testBadCodesAreSkipped(): void
    {
        $result = $this->merger->merge([], [
            'order.getX()' => true,
            'this.foo' => true,
            '' => true,
            'a b' => true,
            'order[0]' => true,
            '1abc' => true,
            // Trailing newline: passes PHP's `$` without the `D` modifier, but the TS
            // isSettableVar regex rejects it — the merger's `D` modifier keeps parity.
            "is_vip\n" => true,
        ]);

        self::assertSame([], $result, 'no non-plain-dotted-identifier code should be applied');
    }

    public function testMidPathScalarCollisionIsReplacedWithAContainer(): void
    {
        // `order_data` starts as a scalar; a dotted override needs it to be a
        // container — the merger overwrites the scalar rather than fatalling.
        $result = $this->merger->merge(
            ['order_data' => 'was-a-string'],
            ['order_data.is_not_virtual' => true]
        );

        self::assertSame(['is_not_virtual' => true], $result['order_data']);
    }

    public function testMaxOverridesCapAppliesExactlyTwoHundred(): void
    {
        $overrides = [];
        for ($i = 0; $i < 201; $i++) {
            $overrides['var_' . $i] = true;
        }

        $result = $this->merger->merge([], $overrides);

        self::assertCount(200, $result, 'MAX_OVERRIDES must cap applied overrides at 200');
    }

    public function testStringAndNumericStringValuesPassThroughUnchanged(): void
    {
        $result = $this->merger->merge([], ['name' => 'Jane', 'n' => '5']);

        self::assertSame('Jane', $result['name']);
        self::assertSame('5', $result['n'], 'a numeric string must not be cast to an int');
    }
}
