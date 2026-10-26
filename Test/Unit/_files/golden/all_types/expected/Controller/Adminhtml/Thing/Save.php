<?php

declare(strict_types=1);

namespace Vendor\Module\Controller\Adminhtml\Thing;

use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\Controller\ResultInterface;
use Vendor\Module\Api\ThingRepositoryInterface;
use Vendor\Module\Model\ThingFactory;

class Save extends Action implements HttpPostActionInterface
{
    public const ADMIN_RESOURCE = 'Vendor_Module::thing';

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
        'quantity',
        'small_number',
        'big_number',
        'priority_level',
        'active',
        'price',
        'rating',
        'weight',
        'reference_code',
        'summary',
        'body',
        'notes',
        'scheduled_date',
        'starts_at',
        'published_at',
    ];

    public function __construct(
        Context $context,
        private readonly ThingRepositoryInterface $repository,
        private readonly ThingFactory $factory,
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

        $id = (int) ($this->getRequest()->getParam('thing_id') ?: 0);

        try {
            $thing = $id ? $this->repository->getById($id) : $this->factory->create();
            $thing->addData($data);
            $this->repository->save($thing);
            $this->messageManager->addSuccessMessage(__('The Thing was saved.'));
        } catch (\Exception $e) {
            $this->messageManager->addErrorMessage($e->getMessage());
            return $redirect->setPath('*/*/edit', ['thing_id' => $id]);
        }
        return $redirect->setPath('*/*/');
    }
}
