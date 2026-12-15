<?php

declare(strict_types=1);

namespace Vendor\Module\Controller\Adminhtml\Comment;

use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\Controller\ResultInterface;
use Vendor\Module\Api\CommentRepositoryInterface;
use Vendor\Module\Model\CommentFactory;

class Save extends Action implements HttpPostActionInterface
{
    public const ADMIN_RESOURCE = 'Vendor_Module::comment';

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
        'store_id',
        'author_id',
        'body',
    ];

    public function __construct(
        Context $context,
        private readonly CommentRepositoryInterface $repository,
        private readonly CommentFactory $factory,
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

        $id = (int) ($this->getRequest()->getParam('comment_id') ?: 0);

        try {
            $comment = $id ? $this->repository->getById($id) : $this->factory->create();
            $comment->addData($data);
            $this->repository->save($comment);
            $this->messageManager->addSuccessMessage(__('The Comment was saved.'));
        } catch (\Exception $e) {
            $this->messageManager->addErrorMessage($e->getMessage());
            return $redirect->setPath('*/*/edit', ['comment_id' => $id]);
        }
        return $redirect->setPath('*/*/');
    }
}
