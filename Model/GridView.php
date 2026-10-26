<?php

declare(strict_types=1);

namespace Nebula\Grid\Model;

use Magento\Framework\Model\AbstractModel;
use Nebula\Grid\Api\V1\Data\GridViewInterface;
use Nebula\Grid\Model\ResourceModel\GridView as GridViewResource;

class GridView extends AbstractModel implements GridViewInterface
{
    protected function _construct(): void
    {
        $this->_init(GridViewResource::class);
    }

    public function getViewId(): ?int
    {
        $value = $this->getData(self::VIEW_ID);
        return $value === null ? null : (int) $value;
    }

    public function setViewId(int $viewId): self
    {
        return $this->setData(self::VIEW_ID, $viewId);
    }

    public function getAdminUserId(): int
    {
        return (int) $this->getData(self::ADMIN_USER_ID);
    }

    public function setAdminUserId(int $adminUserId): self
    {
        return $this->setData(self::ADMIN_USER_ID, $adminUserId);
    }

    public function getGridId(): string
    {
        return (string) $this->getData(self::GRID_ID);
    }

    public function setGridId(string $gridId): self
    {
        return $this->setData(self::GRID_ID, $gridId);
    }

    public function getName(): string
    {
        return (string) $this->getData(self::NAME);
    }

    public function setName(string $name): self
    {
        return $this->setData(self::NAME, $name);
    }

    public function getIsDefault(): bool
    {
        return (bool) $this->getData(self::IS_DEFAULT);
    }

    public function setIsDefault(bool $isDefault): self
    {
        return $this->setData(self::IS_DEFAULT, $isDefault);
    }

    public function getConfig(): string
    {
        return (string) $this->getData(self::CONFIG);
    }

    public function setConfig(string $config): self
    {
        return $this->setData(self::CONFIG, $config);
    }

    public function getSortOrder(): int
    {
        return (int) $this->getData(self::SORT_ORDER);
    }

    public function setSortOrder(int $sortOrder): self
    {
        return $this->setData(self::SORT_ORDER, $sortOrder);
    }
}
