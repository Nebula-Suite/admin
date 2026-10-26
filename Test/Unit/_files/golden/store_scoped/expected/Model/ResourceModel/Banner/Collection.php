<?php

declare(strict_types=1);

namespace Vendor\Module\Model\ResourceModel\Banner;

use Magento\Framework\Model\ResourceModel\Db\Collection\AbstractCollection;
use Vendor\Module\Model\Banner as BannerModel;
use Vendor\Module\Model\ResourceModel\Banner as BannerResource;

class Collection extends AbstractCollection
{
    protected function _construct(): void
    {
        $this->_init(BannerModel::class, BannerResource::class);
    }
}
