<?php

declare(strict_types=1);

namespace Nebula\Passkey\Model\ResourceModel;

use Magento\Framework\Model\ResourceModel\Db\AbstractDb;

class CustomerCredential extends AbstractDb
{
    protected function _construct(): void
    {
        $this->_init('customer_passkey_credential', 'entity_id');
    }
}
