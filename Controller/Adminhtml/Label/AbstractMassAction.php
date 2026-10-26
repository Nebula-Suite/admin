<?php

declare(strict_types=1);

namespace Nebula\ProductLabel\Controller\Adminhtml\Label;

use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\Controller\ResultInterface;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Phrase;
use Nebula\ProductLabel\Api\V1\Data\LabelInterface;
use Nebula\ProductLabel\Api\V1\LabelRepositoryInterface;

/**
 * Shared plumbing for the grid mass actions. A row that throws is counted and skipped rather than
 * aborting the batch, so the merchant is told how many changed instead of guessing.
 */
abstract class AbstractMassAction extends Action implements HttpPostActionInterface
{
    public const ADMIN_RESOURCE = 'Nebula_ProductLabel::manage';

    public function __construct(
        Context $context,
        protected readonly LabelRepositoryInterface $repository
    ) {
        parent::__construct($context);
    }

    /**
     * @param LabelInterface $label
     * @return void
     */
    abstract protected function applyTo(LabelInterface $label): void;

    /**
     * @param int $count
     * @return Phrase
     */
    abstract protected function successMessage(int $count): Phrase;

    public function execute(): ResultInterface
    {
        $redirect = $this->resultRedirectFactory->create();
        $selected = $this->selectedIds();

        if ($selected === []) {
            $this->messageManager->addErrorMessage(__('No product labels were selected.'));

            return $redirect->setPath('*/*/index');
        }

        $changed = 0;
        $failed = 0;

        foreach ($selected as $labelId) {
            try {
                $this->applyTo($this->repository->getById($labelId));
                $changed++;
            } catch (LocalizedException $e) {
                $failed++;
                $this->messageManager->addErrorMessage($e->getMessage());
            } catch (\Exception) {
                $failed++;
            }
        }

        if ($changed > 0) {
            $this->messageManager->addSuccessMessage($this->successMessage($changed));
        }

        if ($failed > 0) {
            $this->messageManager->addErrorMessage(
                __('%1 product label(s) could not be updated and were skipped.', $failed)
            );
        }

        return $redirect->setPath('*/*/index');
    }

    /**
     * The grid posts `ids[]` unless an action declares its own field; `selected` is accepted too.
     *
     * @return int[]
     */
    private function selectedIds(): array
    {
        $selected = $this->getRequest()->getParam('ids') ?? $this->getRequest()->getParam('selected');

        if (!is_array($selected)) {
            return [];
        }

        return array_values(array_filter(array_map('intval', $selected), static fn (int $id): bool => $id > 0));
    }
}
