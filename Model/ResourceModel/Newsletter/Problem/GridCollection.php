<?php

declare(strict_types=1);

namespace Nebula\Theme\Model\ResourceModel\Newsletter\Problem;

use Magento\Newsletter\Model\ResourceModel\Problem\Collection;

/**
 * Newsletter problems with subscriber and queue info joined, as the Problems
 * report needs them. The vendor collection leaves the joins to its caller, so
 * a generic grid provider would otherwise see only the bare problem rows.
 */
class GridCollection extends Collection
{
    /**
     * @return void
     */
    protected function _initSelect()
    {
        parent::_initSelect();
        $this->addSubscriberInfo()->addQueueInfo();
    }
}
