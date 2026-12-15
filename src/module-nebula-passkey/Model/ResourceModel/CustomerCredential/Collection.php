<?php

declare(strict_types=1);

namespace Nebula\Passkey\Model\ResourceModel\CustomerCredential;

use Magento\Framework\Model\ResourceModel\Db\Collection\AbstractCollection;
use Nebula\Passkey\Model\CustomerCredential;
use Nebula\Passkey\Model\ResourceModel\CustomerCredential as ResourceModel;

class Collection extends AbstractCollection
{
    protected $_idFieldName = 'entity_id';

    protected function _construct(): void
    {
        $this->_init(CustomerCredential::class, ResourceModel::class);
    }
}
