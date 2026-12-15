<?php

declare(strict_types=1);

namespace Nebula\ProductLabel\Model;

use Magento\Framework\Model\AbstractModel;
use Nebula\ProductLabel\Api\V1\Data\LabelInterface;
use Nebula\ProductLabel\Model\ResourceModel\Label as LabelResource;

class Label extends AbstractModel implements LabelInterface
{
    protected function _construct(): void
    {
        $this->_init(LabelResource::class);
    }

    public function getLabelId(): ?int
    {
        $value = $this->getData(self::LABEL_ID);
        return $value === null ? null : (int) $value;
    }

    public function setLabelId(int $labelId): self
    {
        return $this->setData(self::LABEL_ID, $labelId);
    }

    public function getName(): ?string
    {
        $value = $this->getData(self::NAME);
        return $value === null ? null : (string) $value;
    }

    public function setName(string $name): self
    {
        return $this->setData(self::NAME, $name);
    }

    public function getIsActive(): bool
    {
        return (bool) $this->getData(self::IS_ACTIVE);
    }

    public function setIsActive(bool $isActive): self
    {
        return $this->setData(self::IS_ACTIVE, $isActive ? 1 : 0);
    }

    public function getType(): string
    {
        $value = (string) $this->getData(self::TYPE);
        return in_array($value, self::TYPES, true) ? $value : self::TYPE_TEXT;
    }

    public function setType(string $type): self
    {
        return $this->setData(self::TYPE, $type);
    }

    public function getText(): ?string
    {
        $value = $this->getData(self::TEXT);
        return $value === null ? null : (string) $value;
    }

    public function setText(?string $text): self
    {
        return $this->setData(self::TEXT, $text);
    }

    public function getImage(): ?string
    {
        $value = $this->getData(self::IMAGE);
        return $value === null || $value === '' ? null : (string) $value;
    }

    public function setImage(?string $image): self
    {
        return $this->setData(self::IMAGE, $image);
    }

    public function getTone(): string
    {
        return Tone::resolve((string) $this->getData(self::TONE));
    }

    public function setTone(string $tone): self
    {
        return $this->setData(self::TONE, $tone);
    }

    public function getShape(): string
    {
        $value = (string) $this->getData(self::SHAPE);
        return in_array($value, self::SHAPES, true) ? $value : self::SHAPE_PILL;
    }

    public function setShape(string $shape): self
    {
        return $this->setData(self::SHAPE, $shape);
    }

    public function getPosition(): string
    {
        $value = (string) $this->getData(self::POSITION);
        return $value !== '' ? $value : self::POSITION_TOP_START;
    }

    public function setPosition(string $position): self
    {
        return $this->setData(self::POSITION, $position);
    }

    public function getSurfaces(): array
    {
        $value = $this->getData(self::SURFACES);
        $list = is_array($value) ? $value : explode(',', (string) $value);

        return array_values(array_intersect(self::SURFACES_ALL, array_map('trim', array_map('strval', $list))));
    }

    public function setSurfaces(array $surfaces): self
    {
        return $this->setData(
            self::SURFACES,
            implode(',', array_values(array_intersect(self::SURFACES_ALL, $surfaces)))
        );
    }

    public function getPriority(): int
    {
        return (int) $this->getData(self::PRIORITY);
    }

    public function setPriority(int $priority): self
    {
        return $this->setData(self::PRIORITY, $priority);
    }

    public function getActiveFrom(): ?string
    {
        $value = $this->getData(self::ACTIVE_FROM);
        return $value === null || $value === '' ? null : (string) $value;
    }

    public function setActiveFrom(?string $activeFrom): self
    {
        return $this->setData(self::ACTIVE_FROM, $activeFrom);
    }

    public function getActiveTo(): ?string
    {
        $value = $this->getData(self::ACTIVE_TO);
        return $value === null || $value === '' ? null : (string) $value;
    }

    public function setActiveTo(?string $activeTo): self
    {
        return $this->setData(self::ACTIVE_TO, $activeTo);
    }

    public function getSource(): string
    {
        $value = (string) $this->getData(self::SOURCE);
        return $value === '' ? self::SOURCE_MANUAL : $value;
    }

    public function setSource(string $source): self
    {
        return $this->setData(self::SOURCE, $source);
    }

    public function getSaleMinPercent(): int
    {
        return (int) $this->getData(self::SALE_MIN_PERCENT);
    }

    public function setSaleMinPercent(int $percent): self
    {
        return $this->setData(self::SALE_MIN_PERCENT, max(0, min(100, $percent)));
    }

    public function getCreatedAt(): ?string
    {
        $value = $this->getData(self::CREATED_AT);
        return $value === null ? null : (string) $value;
    }

    public function getUpdatedAt(): ?string
    {
        $value = $this->getData(self::UPDATED_AT);
        return $value === null ? null : (string) $value;
    }

    public function getStoreIds(): array
    {
        return $this->intList($this->getData(self::STORE_IDS));
    }

    public function setStoreIds(array $storeIds): self
    {
        return $this->setData(self::STORE_IDS, $this->intList($storeIds));
    }

    public function getCustomerGroupIds(): array
    {
        return $this->intList($this->getData(self::CUSTOMER_GROUP_IDS));
    }

    public function setCustomerGroupIds(array $groupIds): self
    {
        return $this->setData(self::CUSTOMER_GROUP_IDS, $this->intList($groupIds));
    }

    public function getProductIds(): array
    {
        return $this->intList($this->getData(self::PRODUCT_IDS));
    }

    public function setProductIds(array $productIds): self
    {
        return $this->setData(
            self::PRODUCT_IDS,
            array_values(array_filter($this->intList($productIds), static fn (int $id): bool => $id > 0))
        );
    }

    public function isAutomatic(): bool
    {
        return $this->getSource() !== self::SOURCE_MANUAL;
    }

    /**
     * @param mixed $value
     * @return int[]
     */
    private function intList(mixed $value): array
    {
        return is_array($value) ? array_values(array_unique(array_map('intval', $value))) : [];
    }
}
