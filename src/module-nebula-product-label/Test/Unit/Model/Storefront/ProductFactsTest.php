<?php

declare(strict_types=1);

namespace Nebula\ProductLabel\Test\Unit\Model\Storefront;

use Nebula\ProductLabel\Model\Storefront\ProductFacts;
use PHPUnit\Framework\TestCase;

class ProductFactsTest extends TestCase
{
    public function testTheDiscountRoundsDownSoALabelNeverClaimsMore(): void
    {
        self::assertSame(19, $this->facts(100.0, 80.4)->discountPercent());
    }

    public function testFloatNoiseDoesNotCostAPercent(): void
    {
        self::assertSame(20, $this->facts(0.3, 0.24)->discountPercent());
        self::assertSame(70, $this->facts(10.0, 3.0)->discountPercent());
    }

    public function testNoDiscountIsZeroIncludingAPriceRise(): void
    {
        self::assertSame(0, $this->facts(10.0, 10.0)->discountPercent());
        self::assertSame(0, $this->facts(10.0, 12.0)->discountPercent());
        self::assertSame(0, $this->facts(0.0, 0.0)->discountPercent());
        self::assertSame(0.0, $this->facts(10.0, 12.0)->discountAmount());
    }

    public function testTheAmountIsRegularMinusFinal(): void
    {
        self::assertEqualsWithDelta(2.5, $this->facts(10.0, 7.5)->discountAmount(), 1e-9);
    }

    private function facts(float $regular, float $final): ProductFacts
    {
        return new ProductFacts(false, null, $regular, $final, true);
    }
}
