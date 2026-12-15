<?php

declare(strict_types=1);

namespace Nebula\Media\Plugin;

use Magento\Framework\Serialize\Serializer\Json;
use Psr\Log\LoggerInterface;
use Nebula\Media\Block\Adminhtml\Assets;
use Nebula\Media\Model\MediaCapabilityPool;
use Throwable;

/**
 * Merges the registered capabilities into the media surface's `x-data` config.
 *
 * Declared on the `Assets` **type**, which `Gallery` extends, so one declaration covers both the
 * always-present picker modal and the standalone page. The block builds its own config and knows
 * nothing about capabilities; this adds the `capabilities` key on the way out.
 *
 * A plugin rather than a constructor dependency on the pool, because `Assets` is free's block and
 * the pool is free's too: the seam being interceptable is what lets a capability's config reach
 * the page without every contributor needing a block of its own.
 *
 * WHY A FAILURE HERE IS SWALLOWED. `getMergedConfig()` throws when a contributed capability
 * returns something unserialisable. That is a bug in the contributing package, and the pool
 * raising it is the point. But this runs while rendering, and letting it escape replaces a
 * working media page with a 500 on every admin screen that carries the modal, which is every
 * one of them. So the page renders without the offending capabilities and the log carries the
 * message the pool wrote. The capability is invisible rather than the admin being unusable.
 */
class CapabilityConfig
{
    public function __construct(
        private readonly MediaCapabilityPool $capabilityPool,
        private readonly Json $json,
        private readonly LoggerInterface $logger
    ) {
    }

    /**
     * @param \Nebula\Media\Block\Adminhtml\Assets $subject
     * @param string $result
     * @return string
     */
    public function afterGetConfigJson(Assets $subject, $result)
    {
        try {
            $capabilities = $this->capabilityPool->getMergedConfig();
        } catch (Throwable $exception) {
            $this->logger->error(
                'Nebula media capabilities were dropped from the page config: ' . $exception->getMessage(),
                ['exception' => $exception]
            );

            return $result;
        }

        try {
            $config = $this->json->unserialize($result);
        } catch (Throwable) {
            // The block did not hand us JSON. Nothing safe to merge into, so leave it be.
            return $result;
        }

        if (!is_array($config)) {
            return $result;
        }

        $config['capabilities'] = $capabilities;

        return $this->json->serialize($config);
    }
}
