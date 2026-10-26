<?php

declare(strict_types=1);

namespace Nebula\Form\Test\Unit\Model\Form;

use Magento\Framework\App\RequestInterface;
use Magento\Framework\Registry;
use PHPUnit\Framework\TestCase;
use Nebula\Form\Model\Form\RouteConditionEvaluator;

class RouteConditionEvaluatorTest extends TestCase
{
    /**
     * @param array<string, mixed> $registry
     * @param array<string, mixed> $params
     */
    private function createEvaluator(array $registry = [], array $params = []): RouteConditionEvaluator
    {
        $registryMock = $this->createStub(Registry::class);
        $registryMock->method('registry')->willReturnCallback(
            static fn (string $key): mixed => $registry[$key] ?? null
        );

        $request = $this->createStub(RequestInterface::class);
        $request->method('getParam')->willReturnCallback(
            static fn (string $key, mixed $default = null): mixed => $params[$key] ?? $default
        );

        return new RouteConditionEvaluator($registryMock, $request);
    }

    public function testAnEmptyGuardMatchesEverything(): void
    {
        $this->assertTrue($this->createEvaluator()->matches([]));
    }

    public function testRegistryValueMustEqual(): void
    {
        $evaluator = $this->createEvaluator(['store_type' => 'website']);

        $this->assertTrue($evaluator->matches(['registry' => ['store_type' => 'website']]));
        $this->assertFalse($evaluator->matches(['registry' => ['store_type' => 'group']]));
    }

    public function testAnAbsentRegistryValueNeverEqualsAWantedOne(): void
    {
        $this->assertFalse(
            $this->createEvaluator()->matches(['registry' => ['store_type' => 'website']])
        );
    }

    /**
     * A param out of a URL is always a string; a value in JSON may be a number.
     * Comparing as strings spares the definition author that distinction.
     */
    public function testScalarsAreComparedAsStrings(): void
    {
        $evaluator = $this->createEvaluator([], ['store' => '1']);

        $this->assertTrue($evaluator->matches(['param' => ['store' => 1]]));
    }

    public function testNullRequiresTheKeyToBeAbsent(): void
    {
        $absent = $this->createEvaluator();
        $present = $this->createEvaluator([], ['product' => '42']);

        $this->assertTrue($absent->matches(['param' => ['product' => null]]));
        $this->assertFalse($present->matches(['param' => ['product' => null]]));
    }

    /**
     * Core's URL rewrite controller switches on `Request::has()`, so `?product=`
     * with no value selects product mode. An absence test has to agree with it,
     * or the Nebula form would mount on a page core is rendering as a chooser.
     */
    public function testAnEmptyStringParamCountsAsPresent(): void
    {
        $evaluator = $this->createEvaluator([], ['product' => '']);

        $this->assertFalse($evaluator->matches(['param' => ['product' => null]]));
        $this->assertTrue($evaluator->matches(['param' => ['product' => true]]));
    }

    public function testTrueRequiresPresenceWhateverTheValue(): void
    {
        $this->assertTrue($this->createEvaluator([], ['id' => '7'])->matches(['param' => ['id' => true]]));
        $this->assertFalse($this->createEvaluator()->matches(['param' => ['id' => true]]));
    }

    public function testEveryEntryMustHold(): void
    {
        $evaluator = $this->createEvaluator(['store_type' => 'website'], ['product' => '9']);

        $this->assertFalse($evaluator->matches([
            'registry' => ['store_type' => 'website'],
            'param' => ['product' => null],
        ]));
    }

    public function testAllThreeUrlRewriteChooserParamsMustBeAbsentTogether(): void
    {
        $guard = ['param' => ['product' => null, 'category' => null, 'cms_page' => null]];

        $this->assertTrue($this->createEvaluator([], ['id' => '4'])->matches($guard));
        $this->assertFalse($this->createEvaluator([], ['category' => '3'])->matches($guard));
    }

    /**
     * Fails closed. A source the engine does not know how to read means the
     * form does not mount, so the legacy page renders alone — rather than both
     * forms rendering on top of each other.
     */
    public function testAnUnknownSourceFailsClosed(): void
    {
        $this->assertFalse($this->createEvaluator()->matches(['session' => ['foo' => 'bar']]));
    }

    public function testANonArrayExpectationSetFailsClosed(): void
    {
        $this->assertFalse($this->createEvaluator()->matches(['registry' => 'store_type']));
    }
}
