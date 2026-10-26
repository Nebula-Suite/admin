<?php

declare(strict_types=1);

namespace Vendor\Module\Controller\Adminhtml\Country;

use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\Controller\ResultInterface;
use Vendor\Module\Api\CountryRepositoryInterface;
use Vendor\Module\Model\CountryFactory;

class Save extends Action implements HttpPostActionInterface
{
    public const ADMIN_RESOURCE = 'Vendor_Module::country';

    /**
     * Fields this form is allowed to persist. The request payload is filtered
     * against this list so a crafted POST cannot mass-assign columns the form
     * does not expose. The primary key is a merchant-supplied value, so it is
     * included here and set on create (it is locked on edit). Keep this in sync with the form fields if
     * you hand-edit the generated form definition.
     *
     * @var string[]
     */
    private const ALLOWED_FIELDS = [
        'code',
        'name',
        'is_active',
    ];

    public function __construct(
        Context $context,
        private readonly CountryRepositoryInterface $repository,
        private readonly CountryFactory $factory,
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

        $id = (string) ($this->getRequest()->getParam('code') ?: '');

        try {
            $country = $id ? $this->repository->getById($id) : $this->factory->create();
            if (!$id) {
                // The merchant supplies the primary key, so a new record already
                // has its id set. Mark it new so AbstractDb INSERTs it instead of
                // running an UPDATE that matches zero rows and reports success.
                $country->setIsObjectNew(true);
            }
            $country->addData($data);
            $this->repository->save($country);
            $this->messageManager->addSuccessMessage(__('The Country was saved.'));
        } catch (\Exception $e) {
            $this->messageManager->addErrorMessage($e->getMessage());
            return $redirect->setPath('*/*/edit', ['code' => $id]);
        }
        return $redirect->setPath('*/*/');
    }
}
