<?php

declare(strict_types=1);

namespace Nebula\UiBridge\Engine;

use Magento\Framework\View\Element\UiComponent\DataProvider\CollectionFactory;

/**
 * Resolves a UI Component data-source name (e.g. `multiblog_instance_listing_data_source`)
 * to its collection FQCN by reading {@see \Magento\Framework\View\Element\UiComponent\DataProvider\CollectionFactory}'s
 * compiled `$collections` map.
 *
 * Magento listings using the generic `Magento\Framework\View\Element\UiComponent\DataProvider\DataProvider`
 * declare their backing collection in `etc/di.xml`:
 *
 *   <type name="Magento\Framework\View\Element\UiComponent\DataProvider\CollectionFactory">
 *     <arguments>
 *       <argument name="collections" xsi:type="array">
 *         <item name="multiblog_instance_listing_data_source" xsi:type="string">Nebula\Multiblog\…\Collection</item>
 *
 * The XML file alone never carries the FQCN — only DI does. The bridge needs
 * the resolved map to populate `dataSource.config.collection` in canonical
 * Nebula JSON. Reflection on the factory's private `$collections` field is
 * the cheapest way to get it; CollectionFactory has no public accessor.
 */
class CollectionFqcnResolver
{
    /** @var array<string, string>|null */
    private ?array $cachedMap = null;

    public function __construct(
        private readonly CollectionFactory $collectionFactory
    ) {
    }

    public function resolve(string $dataSourceName): ?string
    {
        if ($dataSourceName === '') {
            return null;
        }
        $map = $this->loadMap();
        return $map[$dataSourceName] ?? null;
    }

    /** @return array<string, string> */
    private function loadMap(): array
    {
        if ($this->cachedMap !== null) {
            return $this->cachedMap;
        }
        try {
            $reflection = new \ReflectionClass($this->collectionFactory);
            $property = $reflection->getProperty('collections');
            $property->setAccessible(true);
            $value = $property->getValue($this->collectionFactory);
            $this->cachedMap = is_array($value) ? $value : [];
        } catch (\Throwable) {
            $this->cachedMap = [];
        }
        return $this->cachedMap;
    }
}
