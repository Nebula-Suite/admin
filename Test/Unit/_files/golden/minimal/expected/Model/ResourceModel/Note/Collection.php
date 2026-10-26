<?php

declare(strict_types=1);

namespace Vendor\Module\Model\ResourceModel\Note;

use Magento\Framework\Model\ResourceModel\Db\Collection\AbstractCollection;
use Vendor\Module\Model\Note as NoteModel;
use Vendor\Module\Model\ResourceModel\Note as NoteResource;

class Collection extends AbstractCollection
{
    protected function _construct(): void
    {
        $this->_init(NoteModel::class, NoteResource::class);
    }
}
