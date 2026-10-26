<?php

declare(strict_types=1);

namespace Vendor\Module\Controller\Adminhtml\Banner;

use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\Controller\ResultInterface;
use Vendor\Module\Api\BannerRepositoryInterface;
use Vendor\Module\Model\BannerFactory;

class Save extends Action implements HttpPostActionInterface
{
    public const ADMIN_RESOURCE = 'Vendor_Module::banner';

    /**
     * Fields this form is allowed to persist. The request payload is filtered
     * against this list so a crafted POST cannot mass-assign columns the form
     * does not expose. The primary key is intentionally excluded — it comes from
     * the URL, never the request body. Keep this in sync with the form fields if
     * you hand-edit the generated form definition.
     *
     * @var string[]
     */
    private const ALLOWED_FIELDS = [
        'name',
        'store_id',
        'sort_order',
    ];

    public function __construct(
        Context $context,
        private readonly BannerRepositoryInterface $repository,
        private readonly BannerFactory $factory,
    ) {
        parent::__construct($context);
    }

    public function execute(): ResultInterface
    {
        $redirect = $this->resultRedirectFactory->create();
        $data = $this->getRequest()->getPostValue();
        if (!$data) {
            return $redirect->setPath('*/*/');
        }

        // Whitelist: never addData() the raw request payload — that is arbitrary
        // mass-assignment. Only fields the form declares may be persisted.
        $data = array_intersect_key($data, array_flip(self::ALLOWED_FIELDS));

        $id = (int) ($this->getRequest()->getParam('banner_id') ?: 0);

        try {
            $banner = $id ? $this->repository->getById($id) : $this->factory->create();
            $banner->addData($data);
            $this->repository->save($banner);
            $this->messageManager->addSuccessMessage(__('The Banner was saved.'));
        } catch (\Exception $e) {
            $this->messageManager->addErrorMessage($e->getMessage());
            return $redirect->setPath('*/*/edit', ['banner_id' => $id]);
        }
        return $redirect->setPath('*/*/');
    }
}
