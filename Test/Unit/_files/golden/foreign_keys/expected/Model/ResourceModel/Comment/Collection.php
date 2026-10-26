<?php

declare(strict_types=1);

namespace Vendor\Module\Model\ResourceModel\Comment;

use Magento\Framework\Model\ResourceModel\Db\Collection\AbstractCollection;
use Vendor\Module\Model\Comment as CommentModel;
use Vendor\Module\Model\ResourceModel\Comment as CommentResource;

class Collection extends AbstractCollection
{
    protected function _construct(): void
    {
        $this->_init(CommentModel::class, CommentResource::class);
    }
}
