<?php

declare(strict_types=1);

namespace Vendor\Module\Model\ResourceModel\Thing;

use Magento\Framework\Model\ResourceModel\Db\Collection\AbstractCollection;
use Vendor\Module\Model\Thing as ThingModel;
use Vendor\Module\Model\ResourceModel\Thing as ThingResource;

class Collection extends AbstractCollection
{
    protected function _construct(): void
    {
        $this->_init(ThingModel::class, ThingResource::class);
    }
}
