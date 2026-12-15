<?php

declare(strict_types=1);

namespace Nebula\CrudFixture\Model;

use Magento\Framework\Model\AbstractModel;
use Nebula\CrudFixture\Api\V1\Data\CmsBlockInterface;
use Nebula\CrudFixture\Model\ResourceModel\CmsBlock as CmsBlockResource;

class CmsBlock extends AbstractModel implements CmsBlockInterface
{
    protected function _construct(): void
    {
        $this->_init(CmsBlockResource::class);
    }

    public function getBlockId(): ?int
    {
        $value = $this->getData(self::BLOCK_ID);
        return $value === null ? null : (int) $value;
    }

    public function setBlockId(int $blockId): self
    {
        return $this->setData(self::BLOCK_ID, $blockId);
    }

    public function getTitle(): ?string
    {
        $value = $this->getData(self::TITLE);
        return $value === null ? null : (string) $value;
    }

    public function setTitle(string $title): self
    {
        return $this->setData(self::TITLE, $title);
    }

    public function getIdentifier(): ?string
    {
        $value = $this->getData(self::IDENTIFIER);
        return $value === null ? null : (string) $value;
    }

    public function setIdentifier(string $identifier): self
    {
        return $this->setData(self::IDENTIFIER, $identifier);
    }

    public function getContent(): ?string
    {
        $value = $this->getData(self::CONTENT);
        return $value === null ? null : (string) $value;
    }

    public function setContent(?string $content): self
    {
        return $this->setData(self::CONTENT, $content);
    }

    public function getCreationTime(): ?string
    {
        $value = $this->getData(self::CREATION_TIME);
        return $value === null ? null : (string) $value;
    }

    public function setCreationTime(string $creationTime): self
    {
        return $this->setData(self::CREATION_TIME, $creationTime);
    }

    public function getUpdateTime(): ?string
    {
        $value = $this->getData(self::UPDATE_TIME);
        return $value === null ? null : (string) $value;
    }

    public function setUpdateTime(string $updateTime): self
    {
        return $this->setData(self::UPDATE_TIME, $updateTime);
    }

    public function getIsActive(): ?int
    {
        $value = $this->getData(self::IS_ACTIVE);
        return $value === null ? null : (int) $value;
    }

    public function setIsActive(int $isActive): self
    {
        return $this->setData(self::IS_ACTIVE, $isActive);
    }
}
