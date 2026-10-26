<?php

declare(strict_types=1);

namespace {{namespace}}\Controller\Adminhtml\{{entity}};

use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\Controller\ResultInterface;
use {{namespace}}\Api\{{entity}}RepositoryInterface;
use {{namespace}}\Model\{{entity}}Factory;

class Save extends Action implements HttpPostActionInterface
{
    public const ADMIN_RESOURCE = '{{aclResource}}';

    /**
     * Fields this form is allowed to persist. The request payload is filtered
     * against this list so a crafted POST cannot mass-assign columns the form
     * does not expose. {{#if primaryKeyIsIdentity}}The primary key is intentionally excluded — it comes from
     * the URL, never the request body.{{/if}}{{#if primaryKeyNotIdentity}}The primary key is a merchant-supplied value, so it is
     * included here and set on create (it is locked on edit).{{/if}} Keep this in sync with the form fields if
     * you hand-edit the generated form definition.
     *
     * @var string[]
     */
    private const ALLOWED_FIELDS = [
{{#each writableFields}}        '{{name}}',
{{/each}}    ];

    public function __construct(
        Context $context,
        private readonly {{entity}}RepositoryInterface $repository,
        private readonly {{entity}}Factory $factory,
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

        $id = ({{primaryKeyPhpType}}) ($this->getRequest()->getParam('{{primaryKey}}') ?: {{primaryKeyEmpty}});

        try {
            ${{entityVariable}} = $id ? $this->repository->getById($id) : $this->factory->create();
{{#if primaryKeyNotIdentity}}            if (!$id) {
                // The merchant supplies the primary key, so a new record already
                // has its id set. Mark it new so AbstractDb INSERTs it instead of
                // running an UPDATE that matches zero rows and reports success.
                ${{entityVariable}}->setIsObjectNew(true);
            }
{{/if}}            ${{entityVariable}}->addData($data);
            $this->repository->save(${{entityVariable}});
            $this->messageManager->addSuccessMessage(__('The {{label}} was saved.'));
        } catch (\Exception $e) {
            $this->messageManager->addErrorMessage($e->getMessage());
            return $redirect->setPath('*/*/edit', ['{{primaryKey}}' => $id]);
        }
        return $redirect->setPath('*/*/');
    }
}
