<?php

declare(strict_types=1);

namespace Vendor\Module\Model;

use Magento\Framework\Model\AbstractModel;
use Vendor\Module\Api\Data\BannerInterface;
use Vendor\Module\Model\ResourceModel\Banner as BannerResource;

class Banner extends AbstractModel implements BannerInterface
{
    protected function _construct(): void
    {
        $this->_init(BannerResource::class);
    }

    public function getBannerId(): ?int
    {
        $value = $this->getData(self::BANNER_ID);
        return $value === null ? null : (int) $value;
    }

    public function setBannerId(int $bannerId): self
    {
        return $this->setData(self::BANNER_ID, $bannerId);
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

    public function getStoreId(): ?int
    {
        $value = $this->getData(self::STORE_ID);
        return $value === null ? null : (int) $value;
    }

    public function setStoreId(int $storeId): self
    {
        return $this->setData(self::STORE_ID, $storeId);
    }

    public function getSortOrder(): ?int
    {
        $value = $this->getData(self::SORT_ORDER);
        return $value === null ? null : (int) $value;
    }

    public function setSortOrder(int $sortOrder): self
    {
        return $this->setData(self::SORT_ORDER, $sortOrder);
    }

    public function getCreatedAt(): ?string
    {
        $value = $this->getData(self::CREATED_AT);
        return $value === null ? null : (string) $value;
    }

    public function setCreatedAt(string $createdAt): self
    {
        return $this->setData(self::CREATED_AT, $createdAt);
    }

    public function getUpdatedAt(): ?string
    {
        $value = $this->getData(self::UPDATED_AT);
        return $value === null ? null : (string) $value;
    }

    public function setUpdatedAt(string $updatedAt): self
    {
        return $this->setData(self::UPDATED_AT, $updatedAt);
    }
}
