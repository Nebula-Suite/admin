<?php

declare(strict_types=1);

namespace Nebula\Merchandiser\Api\V1;

/**
 * Adds badges to the merchandiser's product cards.
 *
 * The second seam between the free merchandiser and Nebula Pro, the same shape
 * as {@see OrderStrategyInterface}: providers are entries in the DI pool of
 * {@see \Nebula\Merchandiser\Model\Card\CardBadgePool}, the free package ships
 * none, and with no provider installed a card shows exactly what it always did.
 *
 * Asked once per page rather than once per card, so a provider that reads a
 * table reads it once.
 */
interface CardBadgeProviderInterface
{
    /**
     * Tones a badge may take. Anything else is dropped by the pool, so a
     * provider cannot put an arbitrary class on a card.
     */
    public const TONES = ['info', 'ok', 'warning', 'error', 'muted', 'accent'];

    /**
     * Badges for the products on one page.
     *
     * @param list<int> $productIds the page's products, in card order
     * @param int $categoryId
     * @param int $storeId scope the cards are shown in, 0 for admin
     * @return array<int, list<array{label: string, tone: string}>> keyed by product id;
     *         products with nothing to say are left out. Labels are already translated.
     */
    public function getBadges(array $productIds, int $categoryId, int $storeId): array;
}
