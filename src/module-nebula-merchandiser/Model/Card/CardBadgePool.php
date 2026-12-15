<?php

declare(strict_types=1);

namespace Nebula\Merchandiser\Model\Card;

use Magento\Framework\Exception\LocalizedException;
use Nebula\Merchandiser\Api\V1\CardBadgeProviderInterface;
use Psr\Log\LoggerInterface;

/**
 * The registry of card badge providers, filled through `di.xml`.
 *
 * Empty in the free package. Nebula Pro adds its "Pinned" provider from its own
 * `di.xml`, and that is the whole integration.
 */
class CardBadgePool
{
    /** @var list<CardBadgeProviderInterface> */
    private array $providers = [];

    /**
     * @param LoggerInterface $logger
     * @param array<string, CardBadgeProviderInterface> $providers
     * @throws LocalizedException
     */
    public function __construct(
        private readonly LoggerInterface $logger,
        array $providers = []
    ) {
        foreach ($providers as $key => $provider) {
            if (!$provider instanceof CardBadgeProviderInterface) {
                throw new LocalizedException(__(
                    'Merchandiser card badge provider "%1" does not implement CardBadgeProviderInterface.',
                    (string) $key
                ));
            }
            $this->providers[] = $provider;
        }
    }

    /**
     * Every provider's badges for one page, in pool order.
     *
     * A provider that throws is logged and skipped: a badge is decoration, and
     * it does not get to take the page of products down with it.
     *
     * @param list<int> $productIds
     * @param int $categoryId
     * @param int $storeId
     * @return array<int, list<array{label: string, tone: string}>> keyed by product id
     */
    public function forPage(array $productIds, int $categoryId, int $storeId): array
    {
        if ($productIds === []) {
            return [];
        }

        $wanted = array_flip($productIds);
        $out = [];
        foreach ($this->providers as $provider) {
            try {
                $badges = $provider->getBadges($productIds, $categoryId, $storeId);
            } catch (\Throwable $e) {
                $this->logger->error('Merchandiser card badge provider failed: ' . $e->getMessage(), [
                    'provider' => $provider::class,
                    'exception' => $e,
                ]);
                continue;
            }

            foreach ($badges as $productId => $list) {
                if (!isset($wanted[$productId]) || !is_array($list)) {
                    continue;
                }
                foreach ($list as $badge) {
                    $clean = $this->clean($badge);
                    if ($clean !== null) {
                        $out[(int) $productId][] = $clean;
                    }
                }
            }
        }

        return $out;
    }

    /**
     * One badge as the card may show it, or null when it is not one.
     *
     * @param mixed $badge
     * @return array{label: string, tone: string}|null
     */
    private function clean(mixed $badge): ?array
    {
        if (!is_array($badge)) {
            return null;
        }
        $label = $badge['label'] ?? '';
        $label = is_string($label) || $label instanceof \Stringable ? trim((string) $label) : '';
        $tone = (string) ($badge['tone'] ?? '');
        if ($label === '' || !in_array($tone, CardBadgeProviderInterface::TONES, true)) {
            return null;
        }

        return ['label' => $label, 'tone' => $tone];
    }
}
