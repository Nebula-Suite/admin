<?php

declare(strict_types=1);

namespace Nebula\LandingPage\Controller\Adminhtml\Page;

use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\Controller\ResultInterface;
use Magento\Framework\Exception\LocalizedException;
use Nebula\LandingPage\Api\V1\Data\LandingPageInterface;
use Nebula\LandingPage\Api\V1\LandingPageRepositoryInterface;

/**
 * Shared plumbing for the grid mass actions.
 *
 * Each subclass says what to do with one page and what to report; the selection parsing, the
 * per-row failure handling and the redirect are the same everywhere. A row that throws is counted
 * and skipped rather than aborting the batch, because a mass action that stops halfway leaves the
 * merchant with no way to tell which rows were touched.
 */
abstract class AbstractMassAction extends Action implements HttpPostActionInterface
{
    public const ADMIN_RESOURCE = 'Nebula_LandingPage::manage';

    public function __construct(
        Context $context,
        protected readonly LandingPageRepositoryInterface $repository
    ) {
        parent::__construct($context);
    }

    abstract protected function applyTo(LandingPageInterface $page): void;

    abstract protected function successMessage(int $count): \Magento\Framework\Phrase;

    public function execute(): ResultInterface
    {
        $redirect = $this->resultRedirectFactory->create();
        $selected = $this->selectedIds();

        if ($selected === []) {
            $this->messageManager->addErrorMessage(__('No landing pages were selected.'));

            return $redirect->setPath('*/*/index');
        }

        $changed = 0;
        $failed = 0;

        foreach ($selected as $pageId) {
            try {
                $this->applyTo($this->repository->getById($pageId));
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
                __('%1 landing page(s) could not be updated and were skipped.', $failed)
            );
        }

        return $redirect->setPath('*/*/index');
    }

    /**
     * The grid posts `ids[]` unless the action declares its own `field`, which these do not:
     * `toolbar.phtml` passes `$action['field'] ?? 'ids'` straight through to the submit helper.
     * Reading only `selected` therefore matched nothing, and because an empty selection is a
     * legitimate state the controller reported "No landing pages were selected" and did nothing —
     * on every mass action, from a grid that had visibly counted the rows.
     *
     * `selected` is still accepted so a grid that opts into the ui-component field name works too.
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
