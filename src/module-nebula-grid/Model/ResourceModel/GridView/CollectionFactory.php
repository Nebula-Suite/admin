<?php

declare(strict_types=1);

namespace Nebula\Grid\Model\ResourceModel\GridView;

use Magento\Framework\ObjectManagerInterface;

/**
 * Factory for {@see Collection}.
 *
 * See {@see \Nebula\Grid\Model\GridViewFactory} for why this is hand-authored
 * rather than left to Magento's on-demand code generator.
 */
class CollectionFactory
{
    public function __construct(
        private readonly ObjectManagerInterface $objectManager,
        private readonly string $instanceName = Collection::class,
    ) {
    }

    /**
     * @param array<string, mixed> $data
     */
    public function create(array $data = []): Collection
    {
        return $this->objectManager->create($this->instanceName, $data);
    }
}
