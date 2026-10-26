<?php

declare(strict_types=1);

namespace {{namespace}}\Model\ResourceModel\{{entity}};

use Magento\Framework\Model\ResourceModel\Db\Collection\AbstractCollection;
use {{namespace}}\Model\{{entity}} as {{entity}}Model;
use {{namespace}}\Model\ResourceModel\{{entity}} as {{entity}}Resource;

class Collection extends AbstractCollection
{
    protected function _construct(): void
    {
        $this->_init({{entity}}Model::class, {{entity}}Resource::class);
    }
}
