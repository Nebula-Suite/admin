<?php

declare(strict_types=1);

namespace Nebula\Theme\Controller\Adminhtml\Problem;

use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\Controller\ResultInterface;
use Magento\Newsletter\Model\Problem;
use Magento\Newsletter\Model\ResourceModel\Problem\CollectionFactory;

/**
 * Mass action of the Newsletter Problems grid, replacing the legacy grid
 * controller's `_unsubscribe` branch. Works on the problem ids the grid posts as
 * `problem[]`.
 */
class MassUnsubscribe extends Action implements HttpPostActionInterface
{
    public const ADMIN_RESOURCE = 'Magento_Newsletter::problem';

    public function __construct(Context $context, private readonly CollectionFactory $collectionFactory)
    {
        parent::__construct($context);
    }

    /**
     * @return ResultInterface
     */
    public function execute()
    {
        $ids = array_filter((array) $this->getRequest()->getParam('problem', []));

        if ($ids !== []) {
            $collection = $this->collectionFactory->create();
            $collection->addSubscriberInfo()
                ->addFieldToFilter($collection->getResource()->getIdFieldName(), ['in' => $ids])
                ->load();

            foreach ($collection->getItems() as $problem) {
                if ($problem instanceof Problem) {
                    $problem->unsubscribe();
                }
            }

            $this->messageManager->addSuccessMessage(__('We unsubscribed the people you identified.'));
        }

        return $this->resultRedirectFactory->create()->setPath('newsletter/problem/index');
    }
}
