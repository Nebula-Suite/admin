<?php

declare(strict_types=1);

namespace Nebula\System\Model\DataProvider;

use Magento\Framework\Data\Collection;
use Nebula\Grid\Model\DataProvider\CollectionProvider;

/**
 * The Backups grid.
 *
 * `Magento\Backup\Model\Fs\Collection` is a `Data\Collection\Filesystem`, so
 * the generic provider can drive it the way it drives the Cache and Index
 * Management list collections. Two things about *this* collection's rows need
 * translating first, and both are silent failures rather than errors, which is
 * why they are handled here rather than left to the grid definition.
 *
 * A backup row carries its timestamp twice: `time` as a unix integer and
 * `date_object` as a `DateTime`. The date column reads unix timestamps now, so
 * `time` is left exactly as it is — the Download and Rollback routes need the
 * raw value, and rewriting it here would break both. `date_object` is dropped
 * outright: casting a DateTime raises an `Error` rather than an `Exception`,
 * so it would take out anything that stringifies a cell, CSV export included.
 *
 * ## Why the date filter is applied here rather than generically
 *
 * `Filesystem::addFieldToFilter()` compares the filter value against the raw
 * row value with `<` and `>`. The row value is a unix integer, and the generic
 * date path in `CollectionProvider` produces a `'Y-m-d H:i:s'` string, so the
 * comparison would be string-against-integer.
 *
 * An earlier version tried to fix that by converting the bounds to timestamps
 * before delegating. It did not work, and the reason is worth keeping: the
 * `time` column declares `filter: "date"`, so the generic path then ran its own
 * `dayBoundary()` over the converted value, appended a time-of-day, failed to
 * reparse `"1785283200 00:00:00"`, and passed that string down. The comparison
 * stayed a string comparison, and because `strtotime()` reads PHP's default
 * timezone rather than the store's, the bounds were also wrong by the offset
 * between them. Measured on this install (store `America/Los_Angeles`, PHP
 * `UTC`): filtering for 28 July returned the backup the grid displays as
 * **27 July**, and filtering for 29 July returned two rows, one of them shown
 * as 28 July.
 *
 * So the bounds are taken out of the params entirely and applied in
 * `prepareCollection()`, which runs before the generic filter loop. The generic
 * date path never sees them, and the collection is handed two integers computed
 * in the store's timezone — the same timezone the column is displayed in, which
 * is what makes "filter for the 28th" mean the rows labelled the 28th.
 */
class BackupGridProvider extends CollectionProvider
{
    /** Grid column, and the collection field, holding the unix timestamp. */
    private const TIME_FIELD = 'time';

    /** @var array{from?: int, to?: int} bounds for the current getData() call */
    private array $timeRange = [];

    /**
     * @param array<string, mixed> $config
     * @param array<string, mixed> $params
     * @return array{items: array<int, array<string, mixed>>, totalCount: int}
     */
    public function getData(array $config, array $params = []): array
    {
        // Reset per call: the provider is resolved once and answers every
        // request, so a range left over from a previous one would silently
        // filter a later unfiltered grid.
        [$params, $this->timeRange] = $this->extractTimeRange($params);

        $data = parent::getData($config, $params);

        foreach ($data['items'] as $index => $row) {
            $data['items'][$index] = $this->normaliseRow($row);
        }

        return $data;
    }

    /**
     * Applied before the generic filter loop, so these are the only conditions
     * on `time` and they are integers.
     *
     * @param array<string, mixed> $config
     * @param array<string, mixed> $params
     */
    protected function prepareCollection(
        Collection $collection,
        array $config,
        array $params
    ): Collection {
        $collection = parent::prepareCollection($collection, $config, $params);

        if ($this->timeRange !== []) {
            $collection->addFieldToFilter(self::TIME_FIELD, $this->timeRange);
        }

        return $collection;
    }

    /**
     * Pull `time_from` / `time_to` out of the request and turn them into unix
     * bounds for the whole day, in the store's timezone.
     *
     * @param array<string, mixed> $params
     * @return array{0: array<string, mixed>, 1: array{from?: int, to?: int}}
     */
    private function extractTimeRange(array $params): array
    {
        $range = [];

        foreach ([self::TIME_FIELD . '_from' => 'from', self::TIME_FIELD . '_to' => 'to'] as $key => $bound) {
            $value = $params['filters'][$key] ?? null;

            // Removed whatever it is. A value this method cannot use must not
            // fall through to the generic date path, which would compare a
            // formatted string against an integer row.
            unset($params['filters'][$key]);

            if (!is_string($value) || trim($value) === '') {
                continue;
            }

            $timestamp = $this->dayBoundaryTimestamp($value, $bound === 'to');

            if ($timestamp !== null) {
                $range[$bound] = $timestamp;
            }
        }

        return [$params, $range];
    }

    /**
     * The admin types a date meaning a day in the store's timezone, and the
     * column is displayed in it, so the bounds have to be computed there too —
     * otherwise a row shown as the 28th is missed by a filter for the 28th.
     */
    private function dayBoundaryTimestamp(string $date, bool $endOfDay): ?int
    {
        $time = $endOfDay ? ' 23:59:59' : ' 00:00:00';

        try {
            $moment = new \DateTimeImmutable(
                trim($date) . $time,
                new \DateTimeZone($this->timezone->getConfigTimezone())
            );
        } catch (\Exception) {
            // Unparseable: the filter is dropped, so the grid ignores it rather
            // than comparing every row against nonsense and rendering empty.
            return null;
        }

        return $moment->getTimestamp();
    }

    /**
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    private function normaliseRow(array $row): array
    {
        // A DateTime in a grid row breaks anything that stringifies a cell.
        unset($row['date_object']);

        return $row;
    }
}
