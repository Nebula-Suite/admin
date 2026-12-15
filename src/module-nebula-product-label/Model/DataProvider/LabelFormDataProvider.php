<?php

declare(strict_types=1);

namespace Nebula\ProductLabel\Model\DataProvider;

use Magento\Framework\Exception\NoSuchEntityException;
use Nebula\Component\Api\V1\FormDataProviderInterface;
use Nebula\ProductLabel\Api\V1\Data\LabelInterface;
use Nebula\ProductLabel\Api\V1\LabelRepositoryInterface;
use Nebula\ProductLabel\Model\FormDataKeeper;
use Nebula\ProductLabel\Model\LabelImage;
use Nebula\ProductLabel\Model\StoreTime;

class LabelFormDataProvider implements FormDataProviderInterface
{
    public function __construct(
        private readonly LabelRepositoryInterface $repository,
        private readonly StoreTime $storeTime,
        private readonly LabelImage $labelImage,
        private readonly FormDataKeeper $formData
    ) {
    }

    /**
     * Fields are listed rather than dumped from the model, so a column added later cannot appear in
     * the form by accident. The store multiselect posts and reads as store_id, as on every Nebula
     * form with a store view field.
     *
     * @param array<string, mixed> $config
     * @param array<string, mixed> $params
     * @return array<string, mixed>
     */
    public function getData(array $config, array $params = []): array
    {
        $kept = $this->formData->take();
        $entityId = $params['entityId'] ?? null;
        $stored = $entityId === null ? [] : $this->stored((int) $entityId);

        return array_merge($stored, $kept);
    }

    /**
     * @param int $entityId
     * @return array<string, mixed>
     */
    private function stored(int $entityId): array
    {
        try {
            $label = $this->repository->getById($entityId);
        } catch (NoSuchEntityException) {
            return [];
        }

        return [
            LabelInterface::LABEL_ID => $label->getLabelId(),
            LabelInterface::NAME => $label->getName(),
            LabelInterface::IS_ACTIVE => $label->getIsActive() ? 1 : 0,
            LabelInterface::TYPE => $label->getType(),
            LabelInterface::TEXT => (string) $label->getText(),
            LabelInterface::IMAGE => $this->labelImage->formValue($label->getImage()),
            LabelInterface::TONE => $label->getTone(),
            LabelInterface::SHAPE => $label->getShape(),
            LabelInterface::POSITION => $label->getPosition(),
            'surface_listing' => in_array(LabelInterface::SURFACE_LISTING, $label->getSurfaces(), true) ? 1 : 0,
            'surface_pdp' => in_array(LabelInterface::SURFACE_PDP, $label->getSurfaces(), true) ? 1 : 0,
            'surface_cart' => in_array(LabelInterface::SURFACE_CART, $label->getSurfaces(), true) ? 1 : 0,
            'surface_minicart' => in_array(LabelInterface::SURFACE_MINICART, $label->getSurfaces(), true) ? 1 : 0,
            'surface_checkout' => in_array(LabelInterface::SURFACE_CHECKOUT, $label->getSurfaces(), true) ? 1 : 0,
            LabelInterface::PRIORITY => $label->getPriority(),
            LabelInterface::ACTIVE_FROM => $this->storeTime->toStoreTime($label->getActiveFrom(), $label->getStoreIds()),
            LabelInterface::ACTIVE_TO => $this->storeTime->toStoreTime($label->getActiveTo(), $label->getStoreIds()),
            LabelInterface::SOURCE => $label->getSource(),
            LabelInterface::SALE_MIN_PERCENT => $label->getSaleMinPercent(),
            LabelInterface::CUSTOMER_GROUP_IDS => $label->getCustomerGroupIds(),
            LabelInterface::PRODUCT_IDS => $label->getProductIds(),
            'store_id' => $label->getStoreIds(),
        ];
    }
}
