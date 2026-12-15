<?php

declare(strict_types=1);

namespace Nebula\CrudFixture\Model\ResourceModel\CmsBlock;

use Magento\Framework\Model\ResourceModel\Db\Collection\AbstractCollection;
use Nebula\CrudFixture\Model\CmsBlock as CmsBlockModel;
use Nebula\CrudFixture\Model\ResourceModel\CmsBlock as CmsBlockResource;

class Collection extends AbstractCollection
{
    protected function _construct(): void
    {
        $this->_init(CmsBlockModel::class, CmsBlockResource::class);
    }
}
