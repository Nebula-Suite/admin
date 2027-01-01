<?php

declare(strict_types=1);

namespace Nebula\LandingPage\Controller\Adminhtml\Page;

use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\App\Request\DataPersistorInterface;
use Magento\Framework\Controller\ResultInterface;
use Nebula\Form\Model\Form\SavePipeline;
use Nebula\LandingPage\Api\V1\Data\LandingPageInterface;
use Nebula\LandingPage\Api\V1\LandingPageRepositoryInterface;
use Nebula\LandingPage\Model\DataProvider\LandingPageFormDataProvider;
use Nebula\LandingPage\Model\LandingPageFactory;
use Nebula\LandingPage\Model\SavePayload;

class Save extends Action implements HttpPostActionInterface
{
    public const ADMIN_RESOURCE = 'Nebula_LandingPage::manage';

    private const FORM_ID = 'nebula_landing_page_edit';

    public function __construct(
        Context $context,
        private readonly LandingPageRepositoryInterface $repository,
        private readonly LandingPageFactory $factory,
        private readonly SavePayload $payload,
        private readonly SavePipeline $savePipeline,
        private readonly DataPersistorInterface $dataPersistor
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

        $pageId = (int) ($this->getRequest()->getParam('page_id') ?: 0);

        try {
            // Routed through the pipeline so nebula_form_save_before and _after actually fire on
            // this surface. The subsystem doc records that entity specific save controllers did
            // not dispatch them, which left the documented seam live only for generated forms.
            // Nebula Pro's rule editor is the first real consumer: it needs the posted condition
            // tree and the saved page id together, and the after event carries both.
            $saved = $this->savePipeline->around(
                self::FORM_ID,
                $post,
                ['entityId' => $pageId ?: null],
                fn (array $data): array => ['entityId' => $this->persist($data, $pageId)]
            );

            $this->messageManager->addSuccessMessage(__('The landing page was saved.'));

            foreach ($saved['messages'] as $message) {
                $this->messageManager->addNoticeMessage($message);
            }

            $pageId = (int) $saved['entityId'];
            $this->dataPersistor->clear(LandingPageFormDataProvider::PERSISTOR_KEY);
        } catch (\Exception $e) {
            $this->messageManager->addErrorMessage($e->getMessage());
            $this->dataPersistor->set(
                LandingPageFormDataProvider::PERSISTOR_KEY,
                [LandingPageInterface::PAGE_ID => $pageId] + $post
            );

            $image = $post[LandingPageInterface::OG_IMAGE][0] ?? [];
            if (!empty($image['tmp_name']) || !empty($image['delete'])) {
                $this->messageManager->addNoticeMessage(__('The share image change was not kept. Make it again.'));
            }

            return $pageId > 0
                ? $redirect->setPath('*/*/edit', ['page_id' => $pageId])
                : $redirect->setPath('*/*/new');
        }

        if ($this->getRequest()->getParam('back')) {
            return $redirect->setPath('*/*/edit', ['page_id' => $pageId]);
        }

        return $redirect->setPath('*/*/index');
    }

    /**
     * @param array<string, mixed> $data
     */
    private function persist(array $data, int $pageId): int
    {
        $page = $pageId > 0 ? $this->repository->getById($pageId) : $this->factory->create();

        $this->payload->applyTo($page, $data);
        $this->repository->save($page);

        return (int) $page->getPageId();
    }
}
