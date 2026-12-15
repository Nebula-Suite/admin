<?php

declare(strict_types=1);

namespace Nebula\Merchandiser\Model\Index;

use Magento\Framework\App\ResourceConnection;
use Magento\Framework\Indexer\IndexerInterface;
use Magento\Framework\Indexer\IndexerRegistry;
use Magento\Framework\Indexer\StateInterface;
use Magento\Framework\Stdlib\DateTime\DateTime;
use Psr\Log\LoggerInterface;

/**
 * Whether a shopper can yet see what the merchandiser just saved.
 *
 * ## Why a save needs this at all
 *
 * {@see \Nebula\Merchandiser\Model\Assignment\Writer} invalidates the
 * category index rather than reindexing, deliberately: a merchandiser reorders
 * a category many times in a sitting and a synchronous reindex per save would
 * make the page feel like the category save it replaces. The cost of that
 * choice is a window where `catalog_category_product` is right and the
 * storefront is not, and until this class existed nothing said so. Measured on
 * 2026-09-04: eight products reordered, the diff written correctly, the
 * changelog holding all eight ids, and the category listing unchanged for five
 * hours because this instance has no cron. It read as the feature not working.
 *
 * ## It speaks only when it has something to say
 *
 * Same rule as the sort-order warning: a save on an install whose index is
 * current reports nothing. A line printed after every save is a line nobody
 * reads by the third one, and the state that matters here is rare.
 *
 * Three answers:
 *
 * | State | Means |
 * |---|---|
 * | `current` | the index has no work queued; the listing already shows it |
 * | `pending` | queued, and cron is alive, so the listing follows within a minute |
 * | `stalled` | queued, and nothing is running the queue |
 *
 * ## Why cron liveness, and why not from mview
 *
 * `pending` and `stalled` are the same index state and completely different
 * news, so the difference has to come from outside the indexer. The tempting
 * source is `mview_state.updated`, and it is wrong: `View::update()` returns
 * early when there is no backlog without touching that column, so a healthy
 * instance that has had no catalogue change all morning carries a timestamp
 * hours old — and a save creating the first backlog of the day would be
 * reported as stalled the moment it landed.
 *
 * `cron_schedule` answers the actual question, and the answer is read as an
 * epoch rather than as a string. `executed_at` is a `TIMESTAMP` column, so what
 * it reads back as depends on the connection's timezone — Magento pins that to
 * `+00:00`, but a class whose verdict flips with a session variable is a class
 * waiting to accuse a working cron. `UNIX_TIMESTAMP()` is the same instant
 * under any session timezone, and {@see DateTime::gmtTimestamp()} is the same
 * instant under any PHP one, so the subtraction has nowhere left to go wrong.
 * Measured: reading the column as a string put the verdict exactly two hours
 * out, which is the local offset and nothing else.
 */
class StorefrontFreshness
{
    public const STATE_CURRENT = 'current';
    public const STATE_PENDING = 'pending';
    public const STATE_STALLED = 'stalled';

    /**
     * The indexers that decide what a category listing shows. Both, not one:
     * the two write the same tables from different sides, and the save that
     * prompted this class left its backlog on `catalog_product_category` while
     * `catalog_category_product` reported zero.
     */
    private const INDEXERS = ['catalog_category_product', 'catalog_product_category'];

    /**
     * How long cron may be silent before "the next run" stops being a promise.
     * A healthy install runs it every minute, so fifteen is not a slow queue,
     * it is a queue nobody is reading.
     */
    private const CRON_SILENCE_LIMIT = 900;

    public function __construct(
        private readonly IndexerRegistry $indexerRegistry,
        private readonly ResourceConnection $resource,
        private readonly DateTime $dateTime,
        private readonly LoggerInterface $logger
    ) {
    }

    /**
     * @return array{state: string, message: string, indexers: list<string>}
     */
    public function report(): array
    {
        try {
            $waiting = $this->waiting();
        } catch (\Throwable $e) {
            // A save that already committed is not going to fail over its own
            // progress report. Silence is the safe answer: the merchant sees
            // the save, and the missing line is in the log.
            $this->logger->warning(
                'Nebula merchandiser: could not read the category index state',
                ['exception' => $e]
            );

            return $this->current();
        }

        if ($waiting === []) {
            return $this->current();
        }

        $silence = $this->cronSilence();

        if ($silence === null) {
            return [
                'state' => self::STATE_STALLED,
                'message' => (string) __(
                    'Saved, but the storefront listing will not change yet: the category index has '
                    . 'this save queued and cron has never run on this installation. Until it does, '
                    . 'or someone reindexes, shoppers keep seeing the old order.'
                ),
                'indexers' => $waiting,
            ];
        }

        if ($silence > self::CRON_SILENCE_LIMIT) {
            return [
                'state' => self::STATE_STALLED,
                'message' => (string) __(
                    'Saved, but the storefront listing will not change yet: the category index has '
                    . 'this save queued and cron has not run for %1. Until it does, or someone '
                    . 'reindexes, shoppers keep seeing the old order.',
                    $this->humanise($silence)
                ),
                'indexers' => $waiting,
            ];
        }

        return [
            'state' => self::STATE_PENDING,
            'message' => (string) __(
                'Saved. The storefront listing changes when the category index next runs, '
                . 'usually within a minute.'
            ),
            'indexers' => $waiting,
        ];
    }

    /**
     * @return array{state: string, message: string, indexers: list<string>}
     */
    private function current(): array
    {
        return ['state' => self::STATE_CURRENT, 'message' => '', 'indexers' => []];
    }

    /**
     * Which of the listing's indexers have work queued.
     *
     * A scheduled indexer is judged by its changelog rather than its status: it
     * stays valid while its backlog grows, so status alone reports a queue of
     * ten thousand rows as healthy.
     *
     * @return list<string>
     */
    private function waiting(): array
    {
        $waiting = [];

        foreach (self::INDEXERS as $indexerId) {
            $indexer = $this->indexerRegistry->get($indexerId);

            $queued = $indexer->isScheduled()
                ? $this->backlog($indexer) > 0
                : $indexer->getStatus() !== StateInterface::STATUS_VALID;

            if ($queued) {
                $waiting[] = $indexerId;
            }
        }

        return $waiting;
    }

    /**
     * How many changelog versions the view has not caught up with.
     */
    private function backlog(IndexerInterface $indexer): int
    {
        $view = $indexer->getView();

        return max(0, $view->getChangelog()->getVersion() - (int) $view->getState()->getVersionId());
    }

    /**
     * Seconds since cron last executed anything, or null when it never has.
     *
     * `null` is not "unknown", it is the loudest possible answer: an
     * installation whose `cron_schedule` holds no execution at all has never
     * run cron, which is the state a dev instance sits in and the one that
     * makes every deferred index look like a broken feature.
     */
    private function cronSilence(): ?int
    {
        try {
            $connection = $this->resource->getConnection();
            $latest = $connection->fetchOne(
                $connection->select()->from(
                    $this->resource->getTableName('cron_schedule'),
                    ['last' => new \Zend_Db_Expr('UNIX_TIMESTAMP(MAX(executed_at))')]
                )
            );
        } catch (\Throwable $e) {
            $this->logger->warning(
                'Nebula merchandiser: could not read cron history',
                ['exception' => $e]
            );

            // Unreadable is not evidence of a dead cron, so say the softer
            // thing rather than accusing a working install.
            return 0;
        }

        // Cast rather than test for null: `fetchOne()` is documented as
        // returning a string and returns false, null or '' depending on the
        // driver and on whether MAX() had a row to work with. Every one of
        // those casts to 0, and no real epoch is 0, so one comparison covers
        // the lot without trusting a docblock the driver does not honour.
        //
        // MAX() also skips nulls, so an installation whose cron rows are all
        // still pending lands here too. That is the honest answer: jobs are
        // being scheduled and nothing is running them.
        $executedAt = (int) $latest;

        return $executedAt > 0
            ? max(0, $this->dateTime->gmtTimestamp() - $executedAt)
            : null;
    }

    /**
     * A duration a person reads rather than counts. Deliberately coarse: the
     * difference between four and five hours changes nothing about what to do.
     */
    private function humanise(int $seconds): string
    {
        $minutes = intdiv($seconds, 60);
        if ($minutes < 120) {
            return (string) __('%1 minutes', $minutes);
        }

        $hours = intdiv($minutes, 60);
        if ($hours < 48) {
            return (string) __('%1 hours', $hours);
        }

        return (string) __('%1 days', intdiv($hours, 24));
    }
}
