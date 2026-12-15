<?php

declare(strict_types=1);

namespace Vendor\Module\Api\Data;

interface BannerInterface
{
    public const BANNER_ID = 'banner_id';
    public const NAME = 'name';
    public const STORE_ID = 'store_id';
    public const SORT_ORDER = 'sort_order';
    public const CREATED_AT = 'created_at';
    public const UPDATED_AT = 'updated_at';


    public function getBannerId(): ?int;

    public function setBannerId(int $bannerId): self;

    public function getName(): ?string;

    public function setName(string $name): self;

    public function getStoreId(): ?int;

    public function setStoreId(int $storeId): self;

    public function getSortOrder(): ?int;

    public function setSortOrder(int $sortOrder): self;

    public function getCreatedAt(): ?string;

    public function setCreatedAt(string $createdAt): self;

    public function getUpdatedAt(): ?string;

    public function setUpdatedAt(string $updatedAt): self;
}
