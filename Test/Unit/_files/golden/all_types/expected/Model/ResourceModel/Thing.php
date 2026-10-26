<?php

declare(strict_types=1);

namespace Vendor\Module\Model\ResourceModel;

use Magento\Framework\Model\ResourceModel\Db\AbstractDb;

class Thing extends AbstractDb
{
    protected function _construct(): void
    {
        $this->_init('vendor_module_thing', 'thing_id');
    }
}
