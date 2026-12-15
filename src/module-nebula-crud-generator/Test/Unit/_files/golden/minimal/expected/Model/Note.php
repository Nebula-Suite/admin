<?php

declare(strict_types=1);

namespace Vendor\Module\Model;

use Magento\Framework\Model\AbstractModel;
use Vendor\Module\Api\Data\NoteInterface;
use Vendor\Module\Model\ResourceModel\Note as NoteResource;

class Note extends AbstractModel implements NoteInterface
{
    protected function _construct(): void
    {
        $this->_init(NoteResource::class);
    }

    public function getNoteId(): ?int
    {
        $value = $this->getData(self::NOTE_ID);
        return $value === null ? null : (int) $value;
    }

    public function setNoteId(int $noteId): self
    {
        return $this->setData(self::NOTE_ID, $noteId);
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

    public function getIsActive(): ?bool
    {
        $value = $this->getData(self::IS_ACTIVE);
        return $value === null ? null : (bool) $value;
    }

    public function setIsActive(bool $isActive): self
    {
        return $this->setData(self::IS_ACTIVE, $isActive);
    }
}
