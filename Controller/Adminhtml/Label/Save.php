<?php

declare(strict_types=1);

namespace Nebula\ProductLabel\Controller\Adminhtml\Label;

use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\Controller\ResultInterface;
use Nebula\ProductLabel\Api\V1\Data\LabelInterface;
use Nebula\Form\Model\Form\SavePipeline;
use Nebula\ProductLabel\Api\V1\LabelRepositoryInterface;
use Nebula\ProductLabel\Model\FormDataKeeper;
use Nebula\ProductLabel\Model\LabelFactory;
use Nebula\ProductLabel\Model\SavePayload;

class Save extends Action implements HttpPostActionInterface
{
    public const ADMIN_RESOURCE = 'Nebula_ProductLabel::manage';

    private const FORM_ID = 'nebula_product_label_edit';

    public function __construct(
        Context $context,
        private readonly LabelRepositoryInterface $repository,
        private readonly LabelFactory $factory,
        private readonly SavePayload $payload,
        private readonly SavePipeline $savePipeline,
        private readonly FormDataKeeper $formData
    ) {
        parent::__construct($context);
    }

    public function execute(): ResultInterface
    {
        $redirect = $this->resultRedirectFactory->create();
        $post = $this->getRequest()->getPostValue();

        if (!$post) {
            return $redirect->setPath('*/*/index');
        }

        // The id comes from the URL, never the body, so a crafted post cannot repoint the save.
        $labelId = (int) ($this->getRequest()->getParam('label_id') ?: 0);

        try {
            // Through the pipeline so nebula_form_save_before and _after fire here as on every
            // other Nebula form, which is the seam another module extends this form through.
            $saved = $this->savePipeline->around(
                self::FORM_ID,
                $post,
                ['entityId' => $labelId ?: null],
                fn (array $data): array => ['entityId' => $this->persist($data, $labelId)]
            );

            $this->messageManager->addSuccessMessage(__('The product label was saved.'));

            foreach ($saved['messages'] as $message) {
                $this->messageManager->addNoticeMessage($message);
            }

            $labelId = (int) $saved['entityId'];
        } catch (\Exception $e) {
            $this->messageManager->addErrorMessage($e->getMessage());
            // The posted image is a file descriptor, not a value the form can show again.
            unset($post[LabelInterface::IMAGE]);
            $this->formData->keep($post);

            return $labelId > 0
                ? $redirect->setPath('*/*/edit', ['label_id' => $labelId])
                : $redirect->setPath('*/*/new');
        }

        if ($this->getRequest()->getParam('back')) {
            return $redirect->setPath('*/*/edit', ['label_id' => $labelId]);
        }

        return $redirect->setPath('*/*/index');
    }

    /**
     * @param array<string, mixed> $data
     * @param int $labelId
     * @return int
     */
    private function persist(array $data, int $labelId): int
    {
        $label = $labelId > 0 ? $this->repository->getById($labelId) : $this->factory->create();

        $this->payload->applyTo($label, $data);
        $this->repository->save($label);

        return (int) $label->getLabelId();
    }
}
