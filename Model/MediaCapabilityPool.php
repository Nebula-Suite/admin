<?php

declare(strict_types=1);

namespace Nebula\Media\Model;

use Magento\Framework\Exception\LocalizedException;
use Nebula\Media\Api\V1\MediaCapabilityInterface;

/**
 * The registry of media capabilities, filled through `di.xml`.
 *
 * Copied in shape from {@see \Nebula\Merchandiser\Model\Strategy\StrategyPool}, which is
 * this estate's established answer to "free declares a seam, Pro fills it": validate the
 * interface at construction and name the offender, key by `getCode()`, and police the contract
 * at call time rather than merging whatever arrives.
 *
 * The free package registers `insert`. That is not decoration. A pool whose own author registers
 * nothing has no consumer proving it works, and `docs/ai/knowledge/subsystems/extension-seams.md`
 * records two seams in this estate that decayed exactly that way. The merchandiser precedent
 * registers `manual` for the same reason.
 *
 * WHY THE SHAPE IS VALIDATED. `getMergedConfig()` output is serialised into the page's `x-data`
 * attribute. An object or a closure in there is not a rendering bug, it is a broken page: the
 * attribute fails to parse and the whole media component fails to mount, from a contribution
 * made in a different repository. Refusing the contribution keeps the blast radius on the
 * package that got it wrong.
 */
class MediaCapabilityPool
{
    /** @var array<string, MediaCapabilityInterface> */
    private array $capabilities = [];

    /**
     * @param array<string, MediaCapabilityInterface> $capabilities
     * @throws LocalizedException
     */
    public function __construct(array $capabilities = [])
    {
        foreach ($capabilities as $key => $capability) {
            if (!$capability instanceof MediaCapabilityInterface) {
                throw new LocalizedException(
                    __('Media capability "%1" does not implement MediaCapabilityInterface.', (string) $key)
                );
            }

            $code = $capability->getCode();

            if ($code === '') {
                throw new LocalizedException(
                    __('Media capability "%1" returned an empty code.', (string) $key)
                );
            }

            $this->capabilities[$code] = $capability;
        }
    }

    public function has(string $code): bool
    {
        return isset($this->capabilities[$code]);
    }

    /**
     * Every registered capability the current user can actually use, keyed by code.
     *
     * @return array<string, MediaCapabilityInterface>
     */
    public function getAvailable(): array
    {
        return array_filter(
            $this->capabilities,
            static fn (MediaCapabilityInterface $capability): bool => $capability->isAvailable()
        );
    }

    /**
     * The merged, validated config for the page's `x-data` JSON, keyed by capability code.
     *
     * @return array<string, array<string, mixed>>
     * @throws LocalizedException
     */
    public function getMergedConfig(): array
    {
        $merged = [];

        foreach ($this->getAvailable() as $code => $capability) {
            $config = $capability->getConfig();

            $this->assertSerialisable($code, $config);

            $merged[$code] = $config;
        }

        return $merged;
    }

    /**
     * Refuse anything that cannot survive `json_encode()` into an HTML attribute.
     *
     * @param array<array-key, mixed> $config
     * @throws LocalizedException
     */
    private function assertSerialisable(string $code, array $config): void
    {
        foreach ($config as $key => $value) {
            if (is_array($value)) {
                $this->assertSerialisable($code, $value);

                continue;
            }

            if ($value !== null && !is_scalar($value)) {
                throw new LocalizedException(
                    __(
                        'Media capability "%1" returned a non-scalar value for "%2" (%3). '
                        . 'Capability config is serialised into the page and must be scalars and arrays only.',
                        $code,
                        (string) $key,
                        get_debug_type($value)
                    )
                );
            }
        }
    }
}
