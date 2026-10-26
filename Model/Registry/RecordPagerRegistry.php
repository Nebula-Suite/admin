<?php

declare(strict_types=1);

namespace Nebula\Form\Model\Registry;

use Nebula\Component\Model\Registry\AbstractRegistry;
use Nebula\Form\Api\V1\RecordPagerInterface;

/**
 * Alias → RecordPagerInterface store. Form JSON references a pager by alias
 * (`settings.pager.provider`); bindings are declared in di.xml, mirroring the
 * DataProviderRegistry convention.
 *
 * @api
 */
class RecordPagerRegistry extends AbstractRegistry
{
    public function get(string $alias): RecordPagerInterface
    {
        /** @var RecordPagerInterface $instance */
        $instance = $this->resolve($alias);

        return $instance;
    }

    protected function registryLabel(): string
    {
        return 'record pager';
    }

    protected function assertInstance(string $alias, string $className, object $instance): void
    {
        if (!$instance instanceof RecordPagerInterface) {
            throw new \Magento\Framework\Exception\LocalizedException(
                __(
                    'Record pager alias "%1" resolves to %2, which does not implement %3.',
                    $alias,
                    $className,
                    RecordPagerInterface::class
                )
            );
        }
    }
}
