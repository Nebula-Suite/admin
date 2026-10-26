<?php

declare(strict_types=1);

namespace Nebula\LandingPage\Test\Unit\Model;

use Magento\Framework\Stdlib\DateTime\TimezoneInterface;
use PHPUnit\Framework\TestCase;
use Nebula\LandingPage\Api\V1\Data\LandingPageInterface;
use Nebula\LandingPage\Model\PageAvailability;

class PageAvailabilityTest extends TestCase
{
    private const NOW = '2026-09-02 12:00:00';

    private PageAvailability $availability;

    protected function setUp(): void
    {
        $timezone = $this->createMock(TimezoneInterface::class);
        $timezone->method('date')->willReturn(new \DateTime(self::NOW, new \DateTimeZone('UTC')));

        $this->availability = new PageAvailability($timezone);
    }

    private function page(bool $active, array $storeIds, ?string $from, ?string $to): LandingPageInterface
    {
        $page = $this->createMock(LandingPageInterface::class);
        $page->method('getIsActive')->willReturn($active);
        $page->method('getStoreIds')->willReturn($storeIds);
        $page->method('getActiveFrom')->willReturn($from);
        $page->method('getActiveTo')->willReturn($to);

        return $page;
    }

    public function testAnOpenEndedEnabledPageIsAvailable(): void
    {
        self::assertTrue($this->availability->isAvailable($this->page(true, [1], null, null), 1));
    }

    public function testADisabledPageIsNeverAvailable(): void
    {
        self::assertFalse($this->availability->isAvailable($this->page(false, [1], null, null), 1));
    }

    public function testStoreZeroMeansEveryStoreView(): void
    {
        $page = $this->page(true, [0], null, null);

        self::assertTrue($this->availability->isAvailable($page, 1));
        self::assertTrue($this->availability->isAvailable($page, 7));
    }

    public function testAPageIsNotAvailableInAStoreItIsNotAssignedTo(): void
    {
        self::assertFalse($this->availability->isAvailable($this->page(true, [2], null, null), 1));
    }

    public function testAWindowThatHasNotOpenedYetIsNotAvailable(): void
    {
        $page = $this->page(true, [1], '2026-11-27 00:00:00', null);

        self::assertFalse($this->availability->isAvailable($page, 1));
    }

    public function testAWindowThatHasClosedIsNotAvailable(): void
    {
        $page = $this->page(true, [1], null, '2026-08-01 00:00:00');

        self::assertFalse($this->availability->isAvailable($page, 1));
    }

    public function testAnOpenWindowIsAvailable(): void
    {
        $page = $this->page(true, [1], '2026-09-01 00:00:00', '2026-09-30 23:59:59');

        self::assertTrue($this->availability->isAvailable($page, 1));
    }

    /**
     * Empty strings reach here from a form that posted a blank date and was not normalised. They
     * must read as "no boundary", not as 1970, or an untouched date field takes the page down.
     */
    public function testEmptyStringBoundsAreTreatedAsNoBoundary(): void
    {
        self::assertTrue($this->availability->isAvailable($this->page(true, [1], '', ''), 1));
    }

    public function testOnlyAPageOutsideItsWindowCountsAsOutsideIt(): void
    {
        self::assertTrue($this->availability->isOutsideWindow($this->page(true, [1], null, '2026-09-01 00:00:00'), 1));
        self::assertTrue($this->availability->isOutsideWindow($this->page(true, [0], '2026-09-03 00:00:00', null), 1));
        self::assertFalse($this->availability->isOutsideWindow($this->page(true, [1], null, null), 1));
        self::assertFalse($this->availability->isOutsideWindow($this->page(false, [1], null, '2026-09-01 00:00:00'), 1));
        self::assertFalse($this->availability->isOutsideWindow($this->page(true, [2], null, '2026-09-01 00:00:00'), 1));
    }
}
