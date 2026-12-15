<?php

declare(strict_types=1);

namespace Nebula\Component\Model\Registry;

use Nebula\Component\Api\V1\DataProviderInterface;
use Nebula\Component\Api\V1\DataProviderRegistryInterface;

/**
 * @api
 */
class DataProviderRegistry extends AbstractRegistry implements DataProviderRegistryInterface
{
    public function get(string $alias): DataProviderInterface
    {
        /** @var \Nebula\Component\Api\V1\DataProviderInterface $instance */
        $instance = $this->resolve($alias);

        return $instance;
    }

    protected function registryLabel(): string
    {
        return 'data provider';
    }

    protected function assertInstance(string $alias, string $className, object $instance): void
    {
        if (!$instance instanceof DataProviderInterface) {
            throw new \Magento\Framework\Exception\LocalizedException(
                __(
                    'Data provider alias "%1" resolves to %2, which does not implement %3.',
                    $alias,
                    $className,
                    DataProviderInterface::class
                )
            );
        }
    }
}
