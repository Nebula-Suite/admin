<?php

declare(strict_types=1);

namespace Nebula\Grid\Api\V1;

use Nebula\Grid\Api\V1\Data\GridViewInterface;

interface GridViewRepositoryInterface
{
    public function save(GridViewInterface $view): GridViewInterface;

    public function getById(int $viewId): GridViewInterface;

    public function deleteById(int $viewId): void;

    /** @return GridViewInterface[] */
    public function getListForUser(int $adminUserId, string $gridId): array;
}
