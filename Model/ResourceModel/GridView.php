<?php

declare(strict_types=1);

namespace Nebula\Grid\Model\ResourceModel;

use Magento\Framework\Model\ResourceModel\Db\AbstractDb;

class GridView extends AbstractDb
{
    protected function _construct(): void
    {
        $this->_init('nebula_grid_view', 'view_id');
    }
}
