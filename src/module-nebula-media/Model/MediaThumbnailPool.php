<?php

declare(strict_types=1);

namespace Nebula\Media\Model;

use Magento\Framework\Exception\LocalizedException;
use Psr\Log\LoggerInterface;
use Nebula\Media\Api\V1\MediaThumbnailProviderInterface;
use Throwable;

/**
 * The registry of thumbnail providers, filled through `di.xml`.
 *
 * Same shape as {@see MediaCapabilityPool} and, behind it, NebulaMerchandiser's `StrategyPool`:
 * validate the interface at construction and name the offender.
 *
 * Order matters here in a way it does not for capabilities. Providers are asked in registration
 * order and the first non-null answer wins, so `sortOrder` in di.xml is the whole of the
 * negotiation between free's route and whatever a Pro package can render better.
 *
 * A PROVIDER THAT THROWS IS SKIPPED, not fatal. A thumbnail is decoration on a row that is
 * otherwise correct: losing one should cost a tile its preview, not cost the merchant the listing.
 */
class MediaThumbnailPool
{
    /** @var MediaThumbnailProviderInterface[] */
    private array $providers = [];

    /**
     * @param MediaThumbnailProviderInterface[] $providers
     * @throws LocalizedException
     */
    public function __construct(
        private readonly LoggerInterface $logger,
        array $providers = []
    ) {
        foreach ($providers as $key => $provider) {
            if (!$provider instanceof MediaThumbnailProviderInterface) {
                throw new LocalizedException(
                    __('Media thumbnail provider "%1" does not implement MediaThumbnailProviderInterface.', (string) $key)
                );
            }

            $this->providers[] = $provider;
        }
    }

    /**
     * The first URL a provider will stand behind, or null when none will.
     *
     * Null is a legitimate answer, not a failure: the grid falls back to the full image, which is
     * correct if heavy, rather than rendering a broken tile.
     */
    public function getThumbnailUrl(string $relativePath): ?string
    {
        foreach ($this->providers as $provider) {
            try {
                $url = $provider->getThumbnailUrl($relativePath);
            } catch (Throwable $exception) {
                $this->logger->warning(sprintf(
                    'Nebula media thumbnail provider %s failed for "%s": %s',
                    $provider::class,
                    $relativePath,
                    $exception->getMessage()
                ));

                continue;
            }

            if ($url !== null && $url !== '') {
                return $url;
            }
        }

        return null;
    }
}
