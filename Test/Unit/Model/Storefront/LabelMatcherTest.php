<?php

declare(strict_types=1);

namespace Nebula\ProductLabel\Test\Unit\Model\Storefront;

use Nebula\ProductLabel\Api\V1\Data\LabelInterface;
use Nebula\ProductLabel\Model\Source\ManualSource;
use Nebula\ProductLabel\Model\Source\NewSource;
use Nebula\ProductLabel\Model\Source\OutOfStockSource;
use Nebula\ProductLabel\Model\Source\SaleSource;
use Nebula\ProductLabel\Model\Source\SourceMatcherInterface;
use Nebula\ProductLabel\Model\SourcePool;
use Nebula\ProductLabel\Model\Storefront\LabelMatcher;
use Nebula\ProductLabel\Model\Storefront\ManualAssignments;
use Nebula\ProductLabel\Model\Storefront\ProductFacts;
use PHPUnit\Framework\MockObject\Stub;
use PHPUnit\Framework\TestCase;

class LabelMatcherTest extends TestCase
{
    private const NOW = '2026-11-27 12:00:00';

    /** Product id => manual label ids. */
    private const MANUAL = [1 => [3, 7], 2 => [3]];

    private LabelMatcher $matcher;

    private ManualAssignments&Stub $assignments;

    protected function setUp(): void
    {
        $this->assignments = $this->createStub(ManualAssignments::class);
        $this->assignments->method('labelIdsFor')->willReturnCallback(fn (int $id): array => self::MANUAL[$id] ?? []);
        $this->matcher = new LabelMatcher(new SourcePool([
            LabelInterface::SOURCE_MANUAL => new ManualSource($this->assignments),
            LabelInterface::SOURCE_NEW => new NewSource(),
            LabelInterface::SOURCE_SALE => new SaleSource(),
            LabelInterface::SOURCE_OUT_OF_STOCK => new OutOfStockSource(),
            'fake' => new class implements SourceMatcherInterface {
                public function label(): string
                {
                    return 'Fake';
                }

                public function needsFacts(): bool
                {
                    return false;
                }

                public function prefetch(array $productIds): void
                {
                }

                public function matches(array $label, ?ProductFacts $facts, int $productId): bool
                {
                    return $productId === 5;
                }
            },
        ]));
    }

    public function testStoreZeroMeansEveryStoreView(): void
    {
        $labels = [$this->label(1, [LabelInterface::STORE_IDS => [0]]), $this->label(2, [LabelInterface::STORE_IDS => [2]])];

        self::assertSame([1], $this->ids($this->matcher->forContext($labels, 1, 0, self::NOW, 'listing')));
        self::assertSame([1, 2], $this->ids($this->matcher->forContext($labels, 2, 0, self::NOW, 'listing')));
    }

    public function testNoCustomerGroupMeansEveryGroupAndNotLoggedInIsAGroup(): void
    {
        $labels = [
            $this->label(1, [LabelInterface::CUSTOMER_GROUP_IDS => []]),
            $this->label(2, [LabelInterface::CUSTOMER_GROUP_IDS => [0]]),
            $this->label(3, [LabelInterface::CUSTOMER_GROUP_IDS => [1]]),
        ];

        self::assertSame([1, 2], $this->ids($this->matcher->forContext($labels, 1, 0, self::NOW, 'listing')));
        self::assertSame([1, 3], $this->ids($this->matcher->forContext($labels, 1, 1, self::NOW, 'listing')));
    }

    public function testTheWindowIncludesBothEnds(): void
    {
        $label = $this->label(1, [
            LabelInterface::ACTIVE_FROM => '2026-11-27 12:00:00',
            LabelInterface::ACTIVE_TO => '2026-11-28 00:00:00',
        ]);

        self::assertFalse($this->matcher->inWindow($label, '2026-11-27 11:59:59'));
        self::assertTrue($this->matcher->inWindow($label, '2026-11-27 12:00:00'));
        self::assertTrue($this->matcher->inWindow($label, '2026-11-28 00:00:00'));
        self::assertFalse($this->matcher->inWindow($label, '2026-11-28 00:00:01'));
    }

    public function testAnOpenWindowHasNoBoundary(): void
    {
        self::assertTrue($this->matcher->inWindow($this->label(1), '1999-01-01 00:00:00'));
        self::assertTrue($this->matcher->inWindow($this->label(1, [LabelInterface::ACTIVE_FROM => '']), self::NOW));
    }

    public function testASurfaceTheLabelIsNotOnDropsIt(): void
    {
        $labels = [$this->label(1, [LabelInterface::SURFACES => ['pdp']])];

        self::assertSame([], $this->matcher->forContext($labels, 1, 0, self::NOW, 'listing'));
        self::assertSame([1], $this->ids($this->matcher->forContext($labels, 1, 0, self::NOW, 'pdp')));
    }

    public function testAManualLabelFollowsItsProductList(): void
    {
        $label = $this->label(7);

        self::assertTrue($this->matcher->matches($label, null, 1));
        self::assertFalse($this->matcher->matches($label, null, 2));
    }

    public function testNewFollowsTheProductWindow(): void
    {
        $label = $this->label(1, [LabelInterface::SOURCE => LabelInterface::SOURCE_NEW]);

        self::assertTrue($this->matcher->matches($label, $this->facts(isNew: true), 1));
        self::assertFalse($this->matcher->matches($label, $this->facts(isNew: false), 1));
    }

    public function testSaleNeedsADiscountAndItsMinimum(): void
    {
        $label = $this->label(1, [LabelInterface::SOURCE => LabelInterface::SOURCE_SALE, LabelInterface::SALE_MIN_PERCENT => 20]);
        $any = $this->label(2, [LabelInterface::SOURCE => LabelInterface::SOURCE_SALE, LabelInterface::SALE_MIN_PERCENT => 0]);

        self::assertTrue($this->matcher->matches($label, $this->facts(regular: 100.0, final: 80.0), 1));
        self::assertFalse($this->matcher->matches($label, $this->facts(regular: 100.0, final: 80.5), 1));
        self::assertTrue($this->matcher->matches($any, $this->facts(regular: 100.0, final: 99.0), 1));
        self::assertFalse($this->matcher->matches($any, $this->facts(regular: 100.0, final: 100.0), 1));
    }

    public function testOutOfStockFollowsSalability(): void
    {
        $label = $this->label(1, [LabelInterface::SOURCE => LabelInterface::SOURCE_OUT_OF_STOCK]);

        self::assertTrue($this->matcher->matches($label, $this->facts(salable: false), 1));
        self::assertFalse($this->matcher->matches($label, $this->facts(salable: true), 1));
    }

    public function testAnAutomaticLabelWithoutFactsDoesNotMatch(): void
    {
        self::assertFalse($this->matcher->matches($this->label(1, [LabelInterface::SOURCE => LabelInterface::SOURCE_NEW]), null, 1));
    }

    /**
     * @param int $id
     * @param array<string, mixed> $overrides
     * @return array<string, mixed>
     */
    private function label(int $id, array $overrides = []): array
    {
        return $overrides + [
            LabelInterface::LABEL_ID => $id,
            LabelInterface::SOURCE => LabelInterface::SOURCE_MANUAL,
            LabelInterface::SURFACES => ['listing', 'pdp'],
            LabelInterface::STORE_IDS => [0],
            LabelInterface::CUSTOMER_GROUP_IDS => [],
            LabelInterface::ACTIVE_FROM => null,
            LabelInterface::ACTIVE_TO => null,
            LabelInterface::SALE_MIN_PERCENT => 0,
        ];
    }

    private function facts(
        bool $isNew = false,
        float $regular = 10.0,
        float $final = 10.0,
        bool $salable = true
    ): ProductFacts {
        return new ProductFacts($isNew, null, $regular, $final, $salable);
    }

    /**
     * @param array<int, array<string, mixed>> $labels
     * @return int[]
     */
    private function ids(array $labels): array
    {
        return array_map(static fn (array $label): int => $label[LabelInterface::LABEL_ID], $labels);
    }
}
