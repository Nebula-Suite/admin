<?php

declare(strict_types=1);

namespace Nebula\CrudFixture\Api\V1\Data;

interface CmsBlockInterface
{
    public const BLOCK_ID = 'block_id';
    public const TITLE = 'title';
    public const IDENTIFIER = 'identifier';
    public const CONTENT = 'content';
    public const CREATION_TIME = 'creation_time';
    public const UPDATE_TIME = 'update_time';
    public const IS_ACTIVE = 'is_active';


    public function getBlockId(): ?int;

    public function setBlockId(int $blockId): self;

    public function getTitle(): ?string;

    public function setTitle(string $title): self;

    public function getIdentifier(): ?string;

    public function setIdentifier(string $identifier): self;

    public function getContent(): ?string;

    public function setContent(?string $content): self;

    public function getCreationTime(): ?string;

    public function setCreationTime(string $creationTime): self;

    public function getUpdateTime(): ?string;

    public function setUpdateTime(string $updateTime): self;

    public function getIsActive(): ?int;

    public function setIsActive(int $isActive): self;
}
