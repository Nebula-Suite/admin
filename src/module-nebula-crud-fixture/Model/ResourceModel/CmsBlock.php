<?php

declare(strict_types=1);

namespace Nebula\CrudFixture\Model\ResourceModel;

use Magento\Framework\Model\ResourceModel\Db\AbstractDb;

class CmsBlock extends AbstractDb
{
    protected function _construct(): void
    {
        $this->_init('cms_block', 'block_id');
    }
}
