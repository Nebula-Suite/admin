<?php

declare(strict_types=1);

namespace Nebula\Merchandiser\Model\Assignment;

use Magento\Framework\App\ResourceConnection;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Indexer\IndexerRegistry;
use Psr\Log\LoggerInterface;
use Nebula\Merchandiser\Api\V1\StoreOrderInterface;
use Nebula\Merchandiser\Model\Config;

/**
 * Applies a merchandising diff to `catalog_category_product`.
 *
 * **A diff, never a full list.** The category form save this replaces posted
 * the complete membership on every save and deleted anything missing from it,
 * which turned a truncated render into 247 deleted assignments. Here a product
 * is removed only when the caller names it in `removed`. There is no code path
 * that infers a deletion from an absence, and there must never be one: an
 * import, a second admin or a third-party module can add rows between the read
 * that built the page and the write that lands, and only an explicit diff
 * survives that.
 *
 * **Last write wins against a fresh read.** Positions are re-read inside the
 * transaction, so a concurrent write is overwritten for the products this diff
 * names and left alone for every other.
 *
 * **A store view reorders its own order, never the category.** Where store views
 * can have their own order ({@see StoreOrderInterface}), a diff written for one
 * puts its positions there, and only adding and removing products still reaches
 * `catalog_category_product`, because membership is global.
 */
class Writer
{
    private const INDEXER_CATEGORY_PRODUCT = 'catalog_category_product';

    public function __construct(
        private readonly ResourceConnection $resource,
        private readonly Reader $reader,
        private readonly IndexerRegistry $indexerRegistry,
        private readonly Config $config,
        private readonly LoggerInterface $logger,
        private readonly StoreOrderInterface $storeOrder
    ) {
    }

    /**
     * @param array{
     *     moved?: array<int|string, int|string>,
     *     added?: array<int|string, int|string>,
     *     place?: list<int|string>,
     *     move?: array<int|string, int|string>,
     *     removed?: list<int|string>
     * } $diff `moved` and `added` are `product_id => position`; `place` and `removed` are lists of
     *         ids. `place` means "add these and work out where", for a caller that cannot know.
     *         `move` is `product_id => rank` across the whole category (1 is the top), for a caller
     *         that wants a product on another page and cannot know the positions around it.
     * @param int $storeId the store view whose order the positions are in, 0 for the global order.
     *        Where store views cannot have an order of their own, every store id writes the global one.
     * @return array{written: int, removed: int, total: int}
     * @throws LocalizedException
     */
    public function apply(int $categoryId, array $diff, int $storeId = 0): array
    {
        if ($categoryId <= 0) {
            throw new LocalizedException(__('A merchandising save needs a category.'));
        }

        $storeId = $this->reader->orderScope($storeId);

        return $storeId === 0
            ? $this->applyGlobal($categoryId, $diff)
            : $this->applyToStore($categoryId, $storeId, $diff);
    }

    /**
     * @param array{
     *     moved?: array<int|string, int|string>,
     *     added?: array<int|string, int|string>,
     *     place?: list<int|string>,
     *     move?: array<int|string, int|string>,
     *     removed?: list<int|string>
     * } $diff
     * @return array{written: int, removed: int, total: int}
     * @throws LocalizedException
     */
    private function applyGlobal(int $categoryId, array $diff): array
    {
        $upsert = $this->normalisePositions(($diff['moved'] ?? []) + ($diff['added'] ?? []));
        $place = $this->normaliseIds($diff['place'] ?? []);
        $removed = $this->normaliseIds($diff['removed'] ?? []);

        // `place` is resolved against the whole category rather than against
        // whatever the caller had on screen. The category tab adds a product
        // while showing one filtered page, so it cannot know the real extremes,
        // and guessing them from rendered rows is the mistake this module
        // exists to have stopped making.
        //
        // Resolved *before* the removal rule below, not after: a placement that
        // landed afterwards would quietly reinstate a product the same diff had
        // just asked to remove.
        foreach ($place as $productId) {
            unset($upsert[$productId]);
        }
        $upsert += $this->positionsFor($categoryId, $place);

        $moves = $this->normalisePositions($diff['move'] ?? []);
        if ($moves !== []) {
            $upsert = $this->resolveMoves($categoryId, $upsert, $moves) + $upsert;
        }

        // A product cannot be both placed and removed in one diff. Removal wins:
        // it is the destructive intent, and silently keeping the row would look
        // to the admin like the remove had failed.
        foreach ($removed as $id) {
            unset($upsert[$id]);
        }

        if ($upsert === [] && $removed === []) {
            return ['written' => 0, 'removed' => 0, 'total' => $this->reader->count($categoryId)];
        }

        $connection = $this->resource->getConnection();
        $table = $this->resource->getTableName('catalog_category_product');

        $connection->beginTransaction();
        try {
            if ($removed !== []) {
                $connection->delete($table, [
                    'category_id = ?' => $categoryId,
                    'product_id IN (?)' => $removed,
                ]);
            }

            if ($upsert !== []) {
                $rows = [];
                foreach ($upsert as $productId => $position) {
                    $rows[] = [
                        'category_id' => $categoryId,
                        'product_id' => $productId,
                        'position' => $position,
                    ];
                }
                $connection->insertOnDuplicate($table, $rows, ['position']);
            }

            $connection->commit();
        } catch (\Throwable $e) {
            // Throwable rather than Exception: an \Error must roll back too, or
            // a type error mid-loop leaves the category half-reordered.
            $connection->rollBack();
            $this->logger->error('Nebula merchandiser: assignment write failed', [
                'category_id' => $categoryId,
                'exception' => $e,
            ]);

            throw new LocalizedException(
                __('The product order could not be saved.'),
                $e instanceof \Exception ? $e : null
            );
        }

        $this->invalidateIndex();

        return [
            'written' => count($upsert),
            'removed' => count($removed),
            'total' => $this->reader->count($categoryId),
        ];
    }

    /**
     * A diff written in a store view: membership changes go to the category, every
     * position goes to the store view's own order.
     *
     * Until the store view has an order of its own it shows the global one, so the
     * positions the page sent for added products are global positions and are
     * written as such. Once it has one they are store positions, so the category
     * gets the products at its own top or bottom and the store order gets them
     * where the page put them. A store order is started from the global order only
     * by an actual reorder, never by adding or removing alone.
     *
     * @param array{
     *     moved?: array<int|string, int|string>,
     *     added?: array<int|string, int|string>,
     *     place?: list<int|string>,
     *     move?: array<int|string, int|string>,
     *     removed?: list<int|string>
     * } $diff
     * @return array{written: int, removed: int, total: int}
     * @throws LocalizedException
     */
    private function applyToStore(int $categoryId, int $storeId, array $diff): array
    {
        $own = $this->reader->hasOwnOrder($categoryId, $storeId);
        $added = $this->normalisePositions($diff['added'] ?? []);
        $place = $this->normaliseIds($diff['place'] ?? []);
        $removed = $this->normaliseIds($diff['removed'] ?? []);
        $newlyPlaced = array_values(array_diff($place, array_keys($this->reader->positions($categoryId))));

        $result = $this->applyGlobal($categoryId, $own
            ? ['place' => array_merge(array_keys($added), $place), 'removed' => $removed]
            : ['added' => $added, 'place' => $place, 'removed' => $removed]);

        $order = $this->reader->scopedPositions($categoryId, $storeId);
        $pending = $this->normalisePositions($diff['moved'] ?? []);
        if ($own) {
            $pending += $added;
            $placing = array_values(array_diff($newlyPlaced, array_keys($pending)));
            $pending += self::placeAt(
                array_replace(array_diff_key($order, array_flip($placing)), $pending),
                $placing,
                $this->config->addsToTop()
            );
        }

        $moves = $this->normalisePositions($diff['move'] ?? []);
        if ($moves !== []) {
            $pending = self::planMoves(array_replace($order, $pending), $moves) + $pending;
        }

        $pending = array_diff_key(array_intersect_key($pending, $order), array_flip($removed));
        if ($pending === []) {
            return $result;
        }

        try {
            $this->storeOrder->move($categoryId, $storeId, $pending, $this->reader->positions($categoryId));
        } catch (LocalizedException $e) {
            throw $e;
        } catch (\Throwable $e) {
            $this->logger->error('Nebula merchandiser: store view order write failed', [
                'category_id' => $categoryId,
                'store_id' => $storeId,
                'exception' => $e,
            ]);

            throw new LocalizedException(
                __('The product order could not be saved.'),
                $e instanceof \Exception ? $e : null
            );
        }

        $this->invalidateIndex();

        return [
            'written' => $result['written'] + count(array_diff_key($pending, $added, array_flip($place))),
            'removed' => $result['removed'],
            'total' => $result['total'],
        ];
    }

    /**
     * Drop the store view's own order, so it shows the global order again.
     *
     * @throws LocalizedException when the store id names no store view, or store
     *         views cannot have their own order on this install
     */
    public function resetStoreOrder(int $categoryId, int $storeId): void
    {
        if ($categoryId <= 0 || $this->reader->orderScope($storeId) === 0) {
            throw new LocalizedException(__('Only a store view of a category has an order of its own to reset.'));
        }

        $this->storeOrder->reset($categoryId, $storeId);
        $this->invalidateIndex();
    }

    /**
     * Rewrite the category's positions as a dense 1..n sequence in their current
     * order. Magento leaves duplicates and zeroes behind, which makes every
     * downstream sort depend on the database's tie-breaking rather than on
     * anything a merchandiser chose.
     *
     * In a store view with an order of its own, or one that is about to get one,
     * that store view's order is what gets renumbered.
     *
     * @return array{written: int, removed: int, total: int}
     * @throws LocalizedException
     */
    public function normalise(int $categoryId, int $storeId = 0): array
    {
        $positions = $this->reader->scopedPositions($categoryId, $storeId);

        $dense = [];
        $next = 1;
        foreach (array_keys($positions) as $productId) {
            $dense[$productId] = $next++;
        }

        return $this->apply($categoryId, ['moved' => $dense], $storeId);
    }

    /**
     * The position changes that put each product at its requested rank in the whole category.
     *
     * Reads the category here, so a caller on page 1 can move a product to rank 90 without knowing
     * a single position around it. A product that is not in the category is ignored.
     *
     * @param array<int, int> $pending positions already queued by this diff, which count as current
     * @param array<int, int> $moves `product_id => rank`
     * @return array<int, int> `product_id => position`, only for products whose position changes
     */
    private function resolveMoves(int $categoryId, array $pending, array $moves): array
    {
        return self::planMoves(array_replace($this->reader->positions($categoryId), $pending), $moves);
    }

    /**
     * Pure half of `move`: where each product has to sit so that it lands at its rank.
     *
     * Ordering is `position, product_id`, the Reader's own. A moved product takes the position one
     * above its new predecessor (or one below its successor at the very top), and only the products
     * after it that would otherwise tie or sort before it are pushed down. Everything else keeps the
     * position it had, so a move across pages never renumbers the category.
     *
     * @param array<int, int> $positions every assignment, `product_id => position`
     * @param array<int, int> $moves `product_id => rank`, 1 is the top, clamped to the category
     * @return array<int, int> `product_id => position`, only for products whose position changes
     */
    public static function planMoves(array $positions, array $moves): array
    {
        $current = self::ordered($positions);
        $order = array_keys($current);

        foreach ($moves as $productId => $rank) {
            if (!isset($current[$productId])) {
                continue;
            }

            $rest = array_values(array_diff($order, [$productId]));
            $index = max(0, min($rank - 1, count($rest)));
            array_splice($rest, $index, 0, [$productId]);
            if ($rest === $order) {
                continue;
            }
            $order = $rest;

            $previous = $index > 0 ? $current[$order[$index - 1]] : null;
            $current[$productId] = $previous !== null
                ? $previous + 1
                : (isset($order[1]) ? $current[$order[1]] - 1 : 1);

            for ($i = $index + 1; $i < count($order); $i++) {
                if ($current[$order[$i]] > $current[$order[$i - 1]]) {
                    break;
                }
                $current[$order[$i]] = $current[$order[$i - 1]] + 1;
            }
        }

        return array_diff_assoc($current, $positions);
    }

    /**
     * @param array<int, int> $positions
     * @return array<int, int> the same map ordered by position, then product id
     */
    private static function ordered(array $positions): array
    {
        uksort($positions, static fn (int $a, int $b): int => [$positions[$a], $a] <=> [$positions[$b], $b]);

        return $positions;
    }

    /**
     * Where products land when the caller asks the writer to decide: above the
     * category's current top, or below its bottom, per `add_to_top`.
     *
     * Products already assigned are skipped rather than repositioned. "Add" on
     * something already in the category is a no-op, not a jump to the top, and
     * a merchant clicking it twice should not see the row move.
     *
     * Ids keep the order they arrived in, so picking A then B leaves A above B
     * whichever end they go to.
     *
     * @param list<int> $ids
     * @return array<int, int>
     */
    private function positionsFor(int $categoryId, array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        $existing = $this->reader->positions($categoryId);

        return self::placeAt(
            $existing,
            array_values(array_diff($ids, array_keys($existing))),
            $this->config->addsToTop()
        );
    }

    /**
     * Pure half of {@see positionsFor()}: positions for `$ids` above the top of
     * `$existing` or below its bottom, in the order the ids are given.
     *
     * @param array<int, int> $existing `product_id => position`
     * @param list<int> $ids products not in `$existing`
     * @return array<int, int>
     */
    private static function placeAt(array $existing, array $ids, bool $toTop): array
    {
        if ($ids === []) {
            return [];
        }

        $next = $toTop
            ? ($existing === [] ? 1 : min($existing)) - count($ids)
            : ($existing === [] ? 0 : max($existing)) + 1;

        $positions = [];
        foreach ($ids as $id) {
            $positions[$id] = $next++;
        }

        return $positions;
    }

    private function normalisePositions(array $raw): array
    {
        $out = [];
        foreach ($raw as $productId => $position) {
            $id = (int) $productId;
            if ($id > 0) {
                // NOT clamped to zero. `catalog_category_product.position` is a
                // signed int and negative positions are ordinary in real data —
                // Luma's sample category 8 runs from -339. Clamping folded every
                // negative position onto 0, which is *greater* than the rest of
                // that category, so saving a reorder at the top of the page sent
                // both products to the bottom. Found end to end; an earlier unit
                // test asserted the clamp and was asserting the bug.
                $out[$id] = (int) $position;
            }
        }

        return $out;
    }

    /**
     * @param list<int|string> $raw
     * @return list<int>
     */
    private function normaliseIds(array $raw): array
    {
        $out = [];
        foreach ($raw as $productId) {
            $id = (int) $productId;
            if ($id > 0) {
                $out[$id] = $id;
            }
        }

        return array_values($out);
    }

    /**
     * Invalidate rather than reindex. A merchandiser reorders a category many
     * times in a sitting, and a synchronous reindex on every save would make the
     * page feel like the category save it replaces. An invalid index is picked
     * up by cron on schedule, which is the same contract a category save gives.
     */
    private function invalidateIndex(): void
    {
        try {
            $indexer = $this->indexerRegistry->get(self::INDEXER_CATEGORY_PRODUCT);
            if (!$indexer->isScheduled()) {
                $indexer->invalidate();
            }
        } catch (\Throwable $e) {
            // An unknown indexer id must not fail a save that already committed.
            $this->logger->warning('Nebula merchandiser: could not invalidate the category product index', [
                'exception' => $e,
            ]);
        }
    }
}
