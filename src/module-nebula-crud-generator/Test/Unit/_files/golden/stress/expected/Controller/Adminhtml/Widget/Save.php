<?php

declare(strict_types=1);

namespace Vendor\Module\Controller\Adminhtml\Widget;

use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\Controller\ResultInterface;
use Vendor\Module\Api\WidgetRepositoryInterface;
use Vendor\Module\Model\WidgetFactory;

class Save extends Action implements HttpPostActionInterface
{
    public const ADMIN_RESOURCE = 'Vendor_Module::widget';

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
        'tiny_flag',
        'is_enabled',
        'price_decimal',
        'rating_float',
        'weight_double',
        'code',
        'short_code',
        'summary',
        'body',
        'notes',
        'scheduled_date',
        'starts_at',
        'published_at',
        'store_id',
        'data',
    ];

    public function __construct(
        Context $context,
        private readonly WidgetRepositoryInterface $repository,
        private readonly WidgetFactory $factory,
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

        $id = (int) ($this->getRequest()->getParam('widget_id') ?: 0);

        try {
            $widget = $id ? $this->repository->getById($id) : $this->factory->create();
            $widget->addData($data);
            $this->repository->save($widget);
            $this->messageManager->addSuccessMessage(__('The Widget was saved.'));
        } catch (\Exception $e) {
            $this->messageManager->addErrorMessage($e->getMessage());
            return $redirect->setPath('*/*/edit', ['widget_id' => $id]);
        }
        return $redirect->setPath('*/*/');
    }
}
