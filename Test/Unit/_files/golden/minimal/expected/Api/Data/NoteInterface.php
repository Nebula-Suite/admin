<?php

declare(strict_types=1);

namespace Vendor\Module\Api\Data;

interface NoteInterface
{
    public const NOTE_ID = 'note_id';
    public const NAME = 'name';
    public const IS_ACTIVE = 'is_active';


    public function getNoteId(): ?int;

    public function setNoteId(int $noteId): self;

    public function getName(): ?string;

    public function setName(string $name): self;

    public function getIsActive(): ?bool;

    public function setIsActive(bool $isActive): self;
}
