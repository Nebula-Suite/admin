<?php

declare(strict_types=1);

namespace Nebula\Theme\ViewModel;

use Magento\Framework\Locale\ResolverInterface;
use Magento\Framework\Stdlib\DateTime\TimezoneInterface;
use Magento\Framework\View\Element\Block\ArgumentInterface;

/**
 * The date pill and dashboard greeting in the admin, in the store's timezone and the admin user's interface locale.
 */
class HeaderDate implements ArgumentInterface
{
    public function __construct(
        private readonly TimezoneInterface $timezone,
        private readonly ResolverInterface $localeResolver
    ) {
    }

    /**
     * The weekday name, e.g. "Thursday".
     *
     * @param \DateTimeInterface|null $at Defaults to now.
     * @return string
     */
    public function day(?\DateTimeInterface $at = null): string
    {
        return $this->format($at, \IntlDateFormatter::NONE, 'EEEE');
    }

    /**
     * The long date, e.g. "October 15, 2026".
     *
     * @param \DateTimeInterface|null $at Defaults to now.
     * @return string
     */
    public function date(?\DateTimeInterface $at = null): string
    {
        return $this->format($at, \IntlDateFormatter::LONG);
    }

    /**
     * The hour of the day, 0 to 23, on the store's clock.
     *
     * @param \DateTimeInterface|null $at Defaults to now.
     * @return int
     */
    public function hour(?\DateTimeInterface $at = null): int
    {
        return (int) $this->format($at, \IntlDateFormatter::NONE, 'H');
    }

    /**
     * @param \DateTimeInterface|null $at
     * @param int $dateType
     * @param string|null $pattern
     * @return string
     */
    private function format(?\DateTimeInterface $at, int $dateType, ?string $pattern = null): string
    {
        return $this->timezone->formatDateTime(
            $at ?? new \DateTimeImmutable('now', new \DateTimeZone('UTC')),
            $dateType,
            \IntlDateFormatter::NONE,
            $this->localeResolver->getLocale(),
            $this->timezone->getConfigTimezone(),
            $pattern
        );
    }
}
