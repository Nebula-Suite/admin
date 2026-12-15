<?php

declare(strict_types=1);

namespace Nebula\LandingPage\Model;

use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Phrase;
use Magento\Framework\Stdlib\DateTime\TimezoneInterface;

/**
 * Converts the campaign window between what the merchant types and what the columns hold.
 *
 * The merchant types a wall clock time in the store timezone (`general/locale/timezone`), the
 * columns hold UTC, and PageAvailability compares in UTC. Converting at the form boundary keeps
 * that comparison free of timezones, and keeps a page that is in several store views on one clock.
 */
class CampaignTime
{
    private const STORED = 'Y-m-d H:i:s';

    public function __construct(private readonly TimezoneInterface $timezone)
    {
    }

    /**
     * A posted value as a UTC column value.
     *
     * Accepts the admin locale's short date and time, which is what the datetime field posts with
     * `postFormat: short`, and an ISO `Y-m-d H:i[:s]`, which is what a script or a test sends.
     * Both are read as store time.
     *
     * @param string $posted
     * @param string $label field label for the error message
     * @return string
     * @throws LocalizedException when the value is not a date and time
     */
    public function toUtc(string $posted, string $label): string
    {
        $posted = trim($posted);
        $storeZone = new \DateTimeZone($this->timezone->getConfigTimezone());

        try {
            if (preg_match('/^\d{4}-\d{2}-\d{2}([ T]\d{2}:\d{2}(:\d{2})?)?$/', $posted) === 1) {
                $date = new \DateTime($posted, $storeZone);
            } else {
                $date = $this->timezone->date($posted, null, true, true);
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
     * @return string|null
     */
    public function toStoreTime(?string $utc): ?string
    {
        if ($utc === null || $utc === '') {
            return null;
        }

        try {
            $date = new \DateTime($utc, new \DateTimeZone('UTC'));
        } catch (\Exception) {
            return null;
        }

        return $date->setTimezone(new \DateTimeZone($this->timezone->getConfigTimezone()))->format(self::STORED);
    }
}
