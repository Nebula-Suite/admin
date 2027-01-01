<?php

declare(strict_types=1);

namespace Nebula\LandingPage\Cron;

use Magento\Framework\Event\ManagerInterface;
use Magento\Framework\FlagManager;
use Magento\Framework\Indexer\CacheContextFactory;
use Nebula\LandingPage\Api\V1\Data\LandingPageInterface;
use Nebula\LandingPage\Model\ResourceModel\LandingPage as LandingPageResource;

/**
 * Cleans the cached pages of landing pages that started or ended because time passed.
 *
 * The campaign window is only checked while a page renders, so the full page cache keeps the old
 * answer until a tag clean. The interval runs from the previous run, however long ago that was, so
 * a late or missed run catches up. Everything is compared in UTC, which is what the columns hold.
 */
class CleanWindowBoundaries
{
    public const FLAG = 'nebula_landing_page_window_check';

    private const FORMAT = 'Y-m-d H:i:s';

    /** Without a previous run every boundary that already passed can still have a stale page. */
    private const BEGINNING = '1970-01-01 00:00:01';

    /** A request that rendered just before a boundary can store its page just after the clean. */
    private const OVERLAP = '-1 minute';

    public function __construct(
        private readonly FlagManager $flagManager,
        private readonly LandingPageResource $resource,
        private readonly CacheContextFactory $cacheContextFactory,
        private readonly ManagerInterface $eventManager
    ) {
    }

    public function execute(): void
    {
        $now = new \DateTimeImmutable('now', new \DateTimeZone('UTC'));

        $pageIds = $this->resource->findPagesAffectedByWindow($this->since(), $now->format(self::FORMAT));
        if ($pageIds !== []) {
            $context = $this->cacheContextFactory->create();
            $context->registerEntities(LandingPageInterface::CACHE_TAG, $pageIds);
            // The event, not CacheInterface::clean(): only the event reaches the full page cache and Varnish.
            $this->eventManager->dispatch('clean_cache_by_tags', ['object' => $context]);
        }

        // Remembered only after the clean, so a clean that throws leaves its boundary for the next run.
        $this->flagManager->saveFlag(self::FLAG, $now->format(self::FORMAT));
    }

    /**
     * The UTC moment to look back to.
     *
     * @return string
     */
    private function since(): string
    {
        $last = $this->flagManager->getFlagData(self::FLAG);
        if (!is_string($last) || $last === '') {
            return self::BEGINNING;
        }

        return (new \DateTimeImmutable($last, new \DateTimeZone('UTC')))->modify(self::OVERLAP)->format(self::FORMAT);
    }
}
