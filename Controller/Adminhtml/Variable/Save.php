<?php

declare(strict_types=1);

namespace Nebula\System\Controller\Adminhtml\Variable;

use Magento\Framework\App\Action\HttpPostActionInterface;
use Nebula\Form\Model\Form\SavePipeline;

class Save extends AbstractVariable implements HttpPostActionInterface
{
    public function __construct(
        \Magento\Backend\App\Action\Context $context,
        \Magento\Framework\Registry $coreRegistry,
        \Magento\Backend\Model\View\Result\ForwardFactory $resultForwardFactory,
        \Magento\Framework\Controller\Result\JsonFactory $resultJsonFactory,
        \Magento\Framework\View\Result\PageFactory $resultPageFactory,
        \Magento\Framework\View\LayoutFactory $layoutFactory,
        private readonly SavePipeline $savePipeline
    ) {
        parent::__construct(
            $context,
            $coreRegistry,
            $resultForwardFactory,
            $resultJsonFactory,
            $resultPageFactory,
            $layoutFactory
        );
    }

    public function execute(): \Magento\Backend\Model\View\Result\Redirect
    {
        $variable = $this->initVariable();
        $data = $this->getRequest()->getPost('variable');
        $back = (bool) $this->getRequest()->getParam('back', false);
        $resultRedirect = $this->resultRedirectFactory->create();

        if ($data) {
            $data['variable_id'] = $variable->getId();
            $variable->setData($data);

            try {
                // Both save events fire around this entity's own persistence. See
                // SavePipeline::around().
                $this->savePipeline->around(
                    'variable_edit',
                    $data,
                    ['entityId' => $variable->getId() ?: null],
                    function (array $payload) use ($variable): array {
                        $variable->addData($payload);
                        $variable->save();

                        return ['entityId' => $variable->getId()];
                    }
                );
                $this->messageManager->addSuccess(__('You saved the custom variable.'));

                if ($back) {
                    return $resultRedirect->setPath(
                        'nebulasystem/variable/edit',
                        ['_current' => true, 'variable_id' => $variable->getId()]
                    );
                }

                return $resultRedirect->setPath('nebulasystem/variable/index');
            } catch (\Exception $e) {
                $this->messageManager->addError($e->getMessage());

                return $resultRedirect->setPath('nebulasystem/variable/edit', ['_current' => true]);
            }
        }

        return $resultRedirect->setPath('nebulasystem/variable/index');
    }
}
