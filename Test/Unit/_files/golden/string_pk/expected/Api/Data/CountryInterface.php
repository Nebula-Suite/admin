<?php

declare(strict_types=1);

namespace Vendor\Module\Api\Data;

interface CountryInterface
{
    public const CODE = 'code';
    public const NAME = 'name';
    public const IS_ACTIVE = 'is_active';


    public function getCode(): ?string;

    public function setCode(string $code): self;

    public function getName(): ?string;

    public function setName(string $name): self;

    public function getIsActive(): ?bool;

    public function setIsActive(bool $isActive): self;
}
