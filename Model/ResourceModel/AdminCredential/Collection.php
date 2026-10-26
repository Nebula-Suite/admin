<?php

declare(strict_types=1);

namespace Nebula\Passkey\Model\ResourceModel\AdminCredential;

use Magento\Framework\Model\ResourceModel\Db\Collection\AbstractCollection;
use Nebula\Passkey\Model\AdminCredential;
use Nebula\Passkey\Model\ResourceModel\AdminCredential as ResourceModel;

class Collection extends AbstractCollection
{
    protected $_idFieldName = 'entity_id';

    protected function _construct(): void
    {
        $this->_init(AdminCredential::class, ResourceModel::class);
    }
}
