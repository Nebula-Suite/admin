<?php

declare(strict_types=1);

namespace Vendor\Module\Model\ResourceModel;

use Magento\Framework\Model\ResourceModel\Db\AbstractDb;

class Country extends AbstractDb
{
    /**
     * The primary key is merchant-supplied (not an auto-increment identity):
     * tell AbstractDb the id is not DB-generated, and honour isObjectNew() so a
     * record created with its key already set is INSERTed, not UPDATEd.
     *
     * @var bool
     */
    protected $_isPkAutoIncrement = false;

    /** @var bool */
    protected $_useIsObjectNew = true;

    protected function _construct(): void
    {
        $this->_init('vendor_module_country', 'code');
    }
}
