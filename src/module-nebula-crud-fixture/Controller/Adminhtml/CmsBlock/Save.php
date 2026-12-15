<?php

declare(strict_types=1);

namespace Nebula\CrudFixture\Controller\Adminhtml\CmsBlock;

use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\Controller\ResultInterface;
use Nebula\CrudFixture\Api\V1\CmsBlockRepositoryInterface;
use Nebula\CrudFixture\Model\CmsBlockFactory;

class Save extends Action implements HttpPostActionInterface
{
    public const ADMIN_RESOURCE = 'Nebula_CrudFixture::cmsblock';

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
        'title',
        'identifier',
        'content',
        'is_active',
    ];

    public function __construct(
        Context $context,
        private readonly CmsBlockRepositoryInterface $repository,
        private readonly CmsBlockFactory $factory,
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

        $id = (int) ($this->getRequest()->getParam('block_id') ?: 0);

        try {
            $cmsBlock = $id ? $this->repository->getById($id) : $this->factory->create();
            $cmsBlock->addData($data);
            $this->repository->save($cmsBlock);
            $this->messageManager->addSuccessMessage(__('The Cms Block was saved.'));
        } catch (\Exception $e) {
            $this->messageManager->addErrorMessage($e->getMessage());
            return $redirect->setPath('*/*/edit', ['block_id' => $id]);
        }
        return $redirect->setPath('*/*/');
    }
}
