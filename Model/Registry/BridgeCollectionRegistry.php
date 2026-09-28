<?php

declare(strict_types=1);

namespace Nebula\UiBridge\Model\Registry;

use Magento\Framework\Data\Collection;
use Magento\Framework\ObjectManager\ConfigInterface;
use Nebula\Grid\Api\V1\CollectionRegistryInterface;

/**
 * The collection registry behind the bridge's `bridge.grid.collection` provider.
 *
 * Nebula's registry resolves `config.collection` only as a DI-declared alias, which keeps class names
 * out of hand-written definitions. A bridged grid is different: its collection is what the UI
 * Component's XML and di.xml declare, a class or a DI virtual type, read from disk when the component
 * is transformed and never taken from a request. This registry answers Nebula's aliases exactly as
 * Nebula does, and additionally resolves a name the object manager builds into a {@see Collection}.
 * Anything else still fails the way Nebula's registry fails.
 *
 * It is wired only into the bridge's provider virtual type, so Nebula's own `grid.collection` stays
 * alias-only.
 */
class BridgeCollectionRegistry implements CollectionRegistryInterface
{
    /** @var array<string, bool> */
    private array $isCollection = [];

    /**
     * @param \Nebula\Grid\Api\V1\CollectionRegistryInterface $collections Nebula's registry
     * @param \Magento\Framework\ObjectManager\ConfigInterface $objectManagerConfig
     */
    public function __construct(
        private readonly CollectionRegistryInterface $collections,
        private readonly ConfigInterface $objectManagerConfig
    ) {
    }

    /**
     * @inheritDoc
     */
    public function register(string $alias, string $className): void
    {
        $this->collections->register($alias, $className);
    }

    /**
     * @inheritDoc
     */
    public function resolve(string $alias): string
    {
        if (!$this->collections->has($alias) && $this->isCollection($alias)) {
            return $alias;
        }

        return $this->collections->resolve($alias);
    }

    /**
     * @inheritDoc
     */
    public function has(string $alias): bool
    {
        return $this->collections->has($alias) || $this->isCollection($alias);
    }

    /**
     * @inheritDoc
     */
    public function all(): array
    {
        return $this->collections->all();
    }

    /**
     * Whether the object manager builds this name, class or virtual type, into a collection.
     *
     * @param string $name
     * @return bool
     */
    private function isCollection(string $name): bool
    {
        if (!isset($this->isCollection[$name])) {
            $type = ltrim($this->objectManagerConfig->getInstanceType(ltrim($name, '\\')), '\\');
            $this->isCollection[$name] = $type !== '' && class_exists($type) && is_a($type, Collection::class, true);
        }

        return $this->isCollection[$name];
    }
}
