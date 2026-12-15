<?php

declare(strict_types=1);

namespace Nebula\Grid\Model\ResourceModel\GridView;

use Magento\Framework\Model\ResourceModel\Db\Collection\AbstractCollection;
use Nebula\Grid\Model\GridView as GridViewModel;
use Nebula\Grid\Model\ResourceModel\GridView as GridViewResource;

class Collection extends AbstractCollection
{
    protected function _construct(): void
    {
        $this->_init(GridViewModel::class, GridViewResource::class);
    }
}
