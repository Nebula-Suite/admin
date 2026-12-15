<?php

declare(strict_types=1);

namespace Nebula\ProductLabel\Model;

use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Phrase;
use Magento\Framework\Stdlib\DateTime\TimezoneInterface;
use Magento\Store\Model\ScopeInterface;

/**
 * Converts a label's date window between what the merchant types and what the columns hold.
 *
 * The merchant types store time (`general/locale/timezone` of the label's first store view, the
 * default scope for all store views), the columns hold UTC, and the storefront compares in UTC, so
 * the comparison needs no timezone at all.
 */
class StoreTime
{
    private const STORED = 'Y-m-d H:i:s';

    public function __construct(private readonly TimezoneInterface $timezone)
    {
    }

    /**
     * A posted value as a UTC column value.
     *
     * Takes the admin locale's short date and time, which the datetime field posts with
     * `postFormat: short`, and ISO `Y-m-d H:i[:s]` from a script or a test. Both are store time.
     *
     * @param string $posted
     * @param string $label field label for the error message
     * @param int[] $storeIds the label's store views, zero for all
     * @return string
     * @throws LocalizedException when the value is not a date and time
     */
    public function toUtc(string $posted, string $label, array $storeIds = []): string
    {
        $posted = trim($posted);
        $storeZone = $this->zone($storeIds);

        try {
            if (preg_match('/^\d{4}-\d{2}-\d{2}([ T]\d{2}:\d{2}(:\d{2})?)?$/', $posted) === 1) {
                $date = new \DateTime($posted, $storeZone);
            } else {
                // The locale parse runs in the default zone; its wall clock is what was typed.
                $date = new \DateTime($this->timezone->date($posted, null, true, true)->format(self::STORED), $storeZone);
            }
        } catch (\Exception) {
            throw new LocalizedException(new Phrase('%1 is not a valid date and time.', [$label]));
        }

        return $date->setTimezone(new \DateTimeZone('UTC'))->format(self::STORED);
    }

    /**
     * A UTC column value as store time, for the form to show.
     *
     * @param string|null $utc
     * @param int[] $storeIds the label's store views, zero for all
     * @return string|null
     */
    public function toStoreTime(?string $utc, array $storeIds = []): ?string
    {
        if ($utc === null || $utc === '') {
            return null;
        }

        try {
            $date = new \DateTime($utc, new \DateTimeZone('UTC'));
        } catch (\Exception) {
            return null;
        }

        return $date->setTimezone($this->zone($storeIds))->format(self::STORED);
    }

    /**
     * @param int[] $storeIds
     * @return \DateTimeZone
     */
    private function zone(array $storeIds): \DateTimeZone
    {
        $storeId = (int) ($storeIds[0] ?? 0);

        return new \DateTimeZone((string) (
            $storeId > 0
                ? $this->timezone->getConfigTimezone(ScopeInterface::SCOPE_STORE, (string) $storeId)
                : $this->timezone->getConfigTimezone()
        ));
    }
}
