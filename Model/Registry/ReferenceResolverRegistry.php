<?php

declare(strict_types=1);

namespace Nebula\Component\Model\Registry;

use Nebula\Component\Api\V1\ReferenceResolverInterface;
use Nebula\Component\Api\V1\ReferenceResolverRegistryInterface;

/**
 * @api
 */
class ReferenceResolverRegistry extends AbstractRegistry implements ReferenceResolverRegistryInterface
{
    public function get(string $alias): ReferenceResolverInterface
    {
        /** @var \Nebula\Component\Api\V1\ReferenceResolverInterface $resolver */
        $resolver = $this->resolve($alias);

        return $resolver;
    }

    protected function registryLabel(): string
    {
        return 'reference resolver';
    }

    protected function assertInstance(string $alias, string $className, object $instance): void
    {
        if ($instance instanceof ReferenceResolverInterface) {
            return;
        }

        throw new \Magento\Framework\Exception\LocalizedException(
            __(
                'Reference type "%1" resolves to %2, which does not implement %3.',
                $alias,
                $className,
                ReferenceResolverInterface::class
            )
        );
    }
}
