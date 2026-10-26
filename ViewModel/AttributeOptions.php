<?php

declare(strict_types=1);

namespace Nebula\Theme\ViewModel;

use Magento\Catalog\Model\ResourceModel\Eav\AttributeFactory;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\Module\Manager as ModuleManager;
use Magento\Framework\UrlInterface;
use Magento\Framework\View\Element\Block\ArgumentInterface;
use Magento\Store\Api\Data\StoreInterface;
use Magento\Store\Model\StoreManagerInterface;
use Magento\Swatches\Helper\Data as SwatchHelper;
use Magento\Swatches\Helper\Media as SwatchMedia;
use Magento\Swatches\Model\Swatch;

/**
 * ViewModel for the `attribute_options` snippet (dropdown, multiselect and swatch
 * attribute option editor). Loads existing options, per-store labels and swatches.
 */
class AttributeOptions implements ArgumentInterface
{
    public function __construct(
        private readonly StoreManagerInterface $storeManager,
        private readonly AttributeFactory $attributeFactory,
        private readonly ResourceConnection $resourceConnection,
        private readonly SwatchHelper $swatchHelper,
        private readonly SwatchMedia $swatchMedia,
        private readonly UrlInterface $urlBuilder,
        private readonly ModuleManager $moduleManager
    ) {
    }

    /** Core's swatch image upload, which the visual swatch picker posts to. */
    public function getSwatchUploadUrl(): string
    {
        return $this->urlBuilder->getUrl('swatches/iframe/show');
    }

    /**
     * @return list<StoreInterface>
     */
    public function getStores(): array
    {
        return array_values($this->storeManager->getStores());
    }

    /**
     * @return list<array{id: int, name: string, code: string}>
     */
    public function getStoresData(): array
    {
        $stores = [];
        foreach ($this->getStores() as $store) {
            $stores[] = [
                'id' => (int) $store->getId(),
                'name' => (string) $store->getName(),
                'code' => (string) $store->getCode(),
            ];
        }

        return $stores;
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function getExistingOptions(?int $attributeId): array
    {
        if (!$attributeId) {
            return [];
        }

        $attribute = $this->attributeFactory->create()->load($attributeId);
        $source = $attribute->getSource();
        if ($source === null) {
            return [];
        }

        $connection = $this->resourceConnection->getConnection();
        $optionValueTable = $this->resourceConnection->getTableName('eav_attribute_option_value');
        $optionTable = $this->resourceConnection->getTableName('eav_attribute_option');

        $defaultValues = [];
        $defaultRaw = $attribute->getDefaultValue();
        if ($defaultRaw !== null && $defaultRaw !== '') {
            $defaultValues = explode(',', (string) $defaultRaw);
        }

        // With Swatches off its save plugin is too, so a swatch attribute saves as the dropdown it is stored as.
        $swatchesOn = $this->moduleManager->isEnabled('Magento_Swatches');
        $isVisual = $swatchesOn && $this->swatchHelper->isVisualSwatch($attribute);
        $isSwatch = $isVisual || ($swatchesOn && $this->swatchHelper->isTextSwatch($attribute));
        $swatches = $isSwatch ? $this->storedSwatches((int) $attribute->getId()) : [];

        $existing = [];
        foreach ($source->getAllOptions(false) as $option) {
            if ($option['value'] === '') {
                continue;
            }

            $optionId = $option['value'];

            $storeLabels = [];
            $labelRows = $connection->fetchAll(
                $connection->select()
                    ->from($optionValueTable, ['store_id', 'value'])
                    ->where('option_id = ?', $optionId)
            );
            foreach ($labelRows as $row) {
                $storeLabels[(int) $row['store_id']] = (string) $row['value'];
            }

            $sortOrder = (int) ($connection->fetchOne(
                $connection->select()
                    ->from($optionTable, ['sort_order'])
                    ->where('option_id = ?', $optionId)
            ) ?: 0);

            $existing[] = [
                'id' => $optionId,
                // The source labels options for the current store, which in admin can be a store view.
                'label' => $storeLabels[0] ?? (string) $option['label'],
                'sort_order' => $sortOrder,
                'is_default' => in_array((string) $optionId, $defaultValues, true),
                'store_labels' => $storeLabels,
                'is_new' => false,
                'is_delete' => false,
            ] + ($isSwatch ? $this->swatchFields($swatches[(int) $optionId] ?? [], $isVisual) : []);
        }

        return $existing;
    }

    /**
     * @param array<int, array{type: int, value: string}> $byStore
     * @return array{swatch: string, swatch_url: string}|array{swatch_text: array<int, string>}
     */
    private function swatchFields(array $byStore, bool $isVisual): array
    {
        if (!$isVisual) {
            return ['swatch_text' => array_map(static fn (array $row): string => $row['value'], $byStore)];
        }

        // Core keeps a visual swatch at the admin store only.
        $stored = $byStore[0] ?? null;
        $isImage = $stored !== null && $stored['type'] === Swatch::SWATCH_TYPE_VISUAL_IMAGE && $stored['value'] !== '';

        return [
            'swatch' => $stored['value'] ?? '',
            'swatch_url' => $isImage ? $this->swatchMedia->getSwatchAttributeImage('swatch_thumb', $stored['value']) : '',
        ];
    }

    /**
     * @return array<int, array<int, array{type: int, value: string}>> by option id, then store id
     */
    private function storedSwatches(int $attributeId): array
    {
        $connection = $this->resourceConnection->getConnection();
        $swatchTable = $this->resourceConnection->getTableName('eav_attribute_option_swatch');
        $optionTable = $this->resourceConnection->getTableName('eav_attribute_option');
        $rows = $connection->fetchAll(
            $connection->select()
                ->from(['s' => $swatchTable], ['option_id', 'store_id', 'type', 'value'])
                ->join(['o' => $optionTable], 'o.option_id = s.option_id', [])
                ->where('o.attribute_id = ?', $attributeId)
        );

        $swatches = [];
        foreach ($rows as $row) {
            $swatches[(int) $row['option_id']][(int) $row['store_id']] = [
                'type' => (int) $row['type'],
                'value' => (string) $row['value'],
            ];
        }

        return $swatches;
    }
}
