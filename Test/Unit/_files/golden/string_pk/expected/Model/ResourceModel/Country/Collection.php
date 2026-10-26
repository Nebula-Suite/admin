<?php

declare(strict_types=1);

namespace Vendor\Module\Model\ResourceModel\Country;

use Magento\Framework\Model\ResourceModel\Db\Collection\AbstractCollection;
use Vendor\Module\Model\Country as CountryModel;
use Vendor\Module\Model\ResourceModel\Country as CountryResource;

class Collection extends AbstractCollection
{
    protected function _construct(): void
    {
        $this->_init(CountryModel::class, CountryResource::class);
    }
}
