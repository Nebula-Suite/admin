<?php

declare(strict_types=1);

namespace Nebula\LandingPage\Model;

use Magento\Framework\Stdlib\DateTime\TimezoneInterface;
use Nebula\LandingPage\Api\V1\Data\LandingPageInterface;

/**
 * Whether a landing page should render for a store view right now.
 *
 * Three independent gates: enabled, assigned to this store view, and inside its campaign window.
 * The window is compared in UTC because that is what the columns hold; comparing against the
 * store's local time would move every campaign boundary by the timezone offset.
 */
class PageAvailability
{
    public function __construct(private readonly TimezoneInterface $timezone)
    {
    }

    public function isAvailable(LandingPageInterface $page, int $storeId): bool
    {
        if (!$page->getIsActive()) {
            return false;
        }

        if (!$this->isInStore($page, $storeId)) {
            return false;
        }

        return $this->isInWindow($page);
    }

    /**
     * Enabled and assigned here, but before or after its campaign window. Only this case may
     * redirect: a disabled or unassigned page is not a campaign that ended.
     */
    public function isOutsideWindow(LandingPageInterface $page, int $storeId): bool
    {
        return $page->getIsActive() && $this->isInStore($page, $storeId) && !$this->isInWindow($page);
    }

    private function isInStore(LandingPageInterface $page, int $storeId): bool
    {
        $assigned = $page->getStoreIds();

        return in_array(0, $assigned, true) || in_array($storeId, $assigned, true);
    }

    private function isInWindow(LandingPageInterface $page): bool
    {
        $now = $this->timezone->date(null, null, false)->getTimestamp();

        $from = $page->getActiveFrom();
        if ($from !== null && $from !== '' && strtotime($from . ' UTC') > $now) {
            return false;
        }

        $to = $page->getActiveTo();
        if ($to !== null && $to !== '' && strtotime($to . ' UTC') < $now) {
            return false;
        }

        return true;
    }
}
