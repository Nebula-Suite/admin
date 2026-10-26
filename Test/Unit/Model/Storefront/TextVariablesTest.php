<?php

declare(strict_types=1);

namespace Nebula\ProductLabel\Test\Unit\Model\Storefront;

use Nebula\ProductLabel\Api\V1\Data\LabelInterface;
use Nebula\ProductLabel\Model\Storefront\ProductFacts;
use Nebula\ProductLabel\Model\Storefront\TextVariables;
use PHPUnit\Framework\TestCase;

class TextVariablesTest extends TestCase
{
    private TextVariables $variables;

    private \DateTimeZone $amsterdam;

    protected function setUp(): void
    {
        $this->variables = new TextVariables();
        $this->amsterdam = new \DateTimeZone('Europe/Amsterdam');
    }

    public function testTheDiscountVariablesComeFromTheProduct(): void
    {
        $text = $this->apply('{discount_percent}% off, save {discount_amount}', [], new ProductFacts(false, null, 40.0, 30.0, true));

        self::assertSame('25% off, save €10.00', $text);
    }

    public function testAVariableWithNothingToSayIsEmptyNotLiteral(): void
    {
        self::assertSame('Save', $this->apply('Save {discount_amount}', [], new ProductFacts(false, null, 10.0, 10.0, true)));
        self::assertSame('Ends in days', $this->apply('Ends in {days_left} days', [], null));
    }

    public function testAWordAroundAnEmptyVariableGoesWithIt(): void
    {
        self::assertSame('', $this->apply('-{discount_percent}%', [], null));
        self::assertSame('Sale', $this->apply('Sale -{discount_percent}%', [], new ProductFacts(false, null, 10.0, 10.0, true)));
        self::assertSame('-25%', $this->apply('-{discount_percent}%', [], new ProductFacts(false, null, 40.0, 30.0, true)));
    }

    public function testDaysLeftCountsTodayFromTheLabelEndInStoreTime(): void
    {
        // 23:30 UTC on the 28th is already the 29th in Amsterdam, so the 27th, 28th and 29th remain.
        $label = [LabelInterface::SOURCE => LabelInterface::SOURCE_MANUAL, LabelInterface::ACTIVE_TO => '2026-11-28 23:30:00'];

        self::assertSame('3', $this->apply('{days_left}', $label, null));
    }

    public function testDaysLeftOfANewLabelFollowsTheProductWindow(): void
    {
        $label = [LabelInterface::SOURCE => LabelInterface::SOURCE_NEW, LabelInterface::ACTIVE_TO => '2027-01-01 00:00:00'];

        self::assertSame('1', $this->apply('{days_left}', $label, new ProductFacts(true, '2026-11-27', 1.0, 1.0, true)));
    }

    public function testAnEndInThePastLeavesNoDays(): void
    {
        $label = [LabelInterface::SOURCE => LabelInterface::SOURCE_MANUAL, LabelInterface::ACTIVE_TO => '2026-11-01 00:00:00'];

        self::assertSame('', $this->apply('{days_left}', $label, null));
    }

    public function testOnlyDaysLeftMakesATextDependOnTheDate(): void
    {
        self::assertTrue(TextVariables::dependsOnDate('Ends in {days_left} days'));
        self::assertFalse(TextVariables::dependsOnDate('{discount_percent}% off'));
    }

    /**
     * @param string $text
     * @param array<string, mixed> $label
     * @param ProductFacts|null $facts
     * @return string
     */
    private function apply(string $text, array $label, ?ProductFacts $facts): string
    {
        return $this->variables->apply(
            $text,
            $label,
            $facts,
            new \DateTimeImmutable('2026-11-27 10:00:00', new \DateTimeZone('UTC')),
            $this->amsterdam,
            static fn (float $amount): string => '€' . number_format($amount, 2)
        );
    }
}
