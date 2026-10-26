<?php

declare(strict_types=1);

namespace Nebula\Form\Plugin;

use Magento\Backend\Model\View\Result\Page;
use Magento\Customer\Controller\Adminhtml\Group\NewAction;

class RemoveCustomerGroupEditBlock
{
    public function afterExecute(NewAction $subject, Page $result): Page
    {
        $result->getLayout()->unsetElement('group');

        return $result;
    }
}
