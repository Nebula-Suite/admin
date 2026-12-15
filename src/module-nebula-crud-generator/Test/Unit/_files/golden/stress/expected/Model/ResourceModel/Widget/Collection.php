<?php

declare(strict_types=1);

namespace Vendor\Module\Model\ResourceModel\Widget;

use Magento\Framework\Model\ResourceModel\Db\Collection\AbstractCollection;
use Vendor\Module\Model\Widget as WidgetModel;
use Vendor\Module\Model\ResourceModel\Widget as WidgetResource;

class Collection extends AbstractCollection
{
    protected function _construct(): void
    {
        $this->_init(WidgetModel::class, WidgetResource::class);
    }
}
