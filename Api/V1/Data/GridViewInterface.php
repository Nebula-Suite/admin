<?php

declare(strict_types=1);

namespace Nebula\Grid\Api\V1\Data;

interface GridViewInterface
{
    public const VIEW_ID = 'view_id';
    public const ADMIN_USER_ID = 'admin_user_id';
    public const GRID_ID = 'grid_id';
    public const NAME = 'name';
    public const IS_DEFAULT = 'is_default';
    public const CONFIG = 'config';
    public const SORT_ORDER = 'sort_order';

    public function getViewId(): ?int;

    public function setViewId(int $viewId): self;

    public function getAdminUserId(): int;

    public function setAdminUserId(int $adminUserId): self;

    public function getGridId(): string;

    public function setGridId(string $gridId): self;

    public function getName(): string;

    public function setName(string $name): self;

    public function getIsDefault(): bool;

    public function setIsDefault(bool $isDefault): self;

    public function getConfig(): string;

    public function setConfig(string $config): self;

    public function getSortOrder(): int;

    public function setSortOrder(int $sortOrder): self;
}
