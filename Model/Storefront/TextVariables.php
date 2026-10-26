<?php

declare(strict_types=1);

namespace Nebula\ProductLabel\Model\Storefront;

use Nebula\ProductLabel\Api\V1\Data\LabelInterface;

/**
 * Fills a label's text for one product.
 *
 * `{discount_percent}` is whole percent off, rounded down; `{discount_amount}` the amount off,
 * formatted by the caller in the store currency; `{days_left}` the days the label has left,
 * today included, from the end of a New product's window for a New label and from the label's own
 * Show Until otherwise. A variable with nothing to say takes the word it sits in along, so
 * `-{discount_percent}%` on a product without a discount is empty rather than `-%`.
 */
class TextVariables
{
    public const DISCOUNT_PERCENT = '{discount_percent}';
    public const DISCOUNT_AMOUNT = '{discount_amount}';
    public const DAYS_LEFT = '{days_left}';

    /**
     * @param string $text
     * @param array<string, mixed> $label
     * @param ProductFacts|null $facts
     * @param \DateTimeImmutable $now
     * @param \DateTimeZone $storeZone
     * @param callable(float): string $formatPrice
     * @return string
     */
    public function apply(
        string $text,
        array $label,
        ?ProductFacts $facts,
        \DateTimeImmutable $now,
        \DateTimeZone $storeZone,
        callable $formatPrice
    ): string {
        if (!str_contains($text, '{')) {
            return $text;
        }

        $values = [];
        if (str_contains($text, self::DISCOUNT_PERCENT)) {
            $values[self::DISCOUNT_PERCENT] = $facts !== null && $facts->discountPercent() > 0
                ? (string) $facts->discountPercent()
                : '';
        }
        if (str_contains($text, self::DISCOUNT_AMOUNT)) {
            $values[self::DISCOUNT_AMOUNT] = $facts !== null && $facts->discountAmount() > 0.0
                ? $formatPrice($facts->discountAmount())
                : '';
        }
        if (str_contains($text, self::DAYS_LEFT)) {
            $values[self::DAYS_LEFT] = $this->daysLeft($label, $facts, $now, $storeZone);
        }

        foreach ($values as $variable => $value) {
            if ($value === '') {
                $text = (string) preg_replace('/\S*' . preg_quote($variable, '/') . '\S*/u', '', $text);
            }
        }

        return trim((string) preg_replace('/\s{2,}/u', ' ', strtr($text, $values)));
    }

    /**
     * Whether a text changes from one day to the next, so a cache holding it has to know the date.
     *
     * @param string $text
     * @return bool
     */
    public static function dependsOnDate(string $text): bool
    {
        return str_contains($text, self::DAYS_LEFT);
    }

    /**
     * @param array<string, mixed> $label
     * @param ProductFacts|null $facts
     * @param \DateTimeImmutable $now
     * @param \DateTimeZone $storeZone
     * @return string
     */
    private function daysLeft(array $label, ?ProductFacts $facts, \DateTimeImmutable $now, \DateTimeZone $storeZone): string
    {
        $today = $now->setTimezone($storeZone)->format('Y-m-d');

        if (($label[LabelInterface::SOURCE] ?? '') === LabelInterface::SOURCE_NEW) {
            $lastDay = $facts?->newTo;
        } else {
            $activeTo = (string) ($label[LabelInterface::ACTIVE_TO] ?? '');
            $lastDay = $activeTo === ''
                ? null
                : (new \DateTimeImmutable($activeTo, new \DateTimeZone('UTC')))->setTimezone($storeZone)->format('Y-m-d');
        }

        if ($lastDay === null || $lastDay < $today) {
            return '';
        }

        $days = (new \DateTimeImmutable($today))->diff(new \DateTimeImmutable($lastDay))->days;

        return (string) ((int) $days + 1);
    }
}
