<?php

declare(strict_types=1);

namespace Nebula\Theme\Plugin\Inventory;

use Magento\Backend\Model\Session;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\Controller\Result\Redirect;
use Magento\Framework\Controller\ResultInterface;
use Magento\InventoryAdminUi\Controller\Adminhtml\Source\Save;
use Magento\InventoryApi\Api\Data\SourceInterface;

/**
 * Keeps a failed source save on the record it was editing.
 *
 * Core's `Source\Save` calls `processRedirectAfterFailureSave($resultRedirect,
 * $source)` from all three failure branches without passing `$requestData`. The
 * method's third condition is
 *
 *     !$source->isObjectNew() && !isset($requestData['general']['id_field_name'])
 *
 * which is therefore always true, so *every* failed save redirects to the
 * `new` action — including one that was editing an existing source. The admin
 * lands on a blank Create Source page holding an error about a record they can
 * no longer see, with their edits gone.
 *
 * It is reachable without any unusual data: `inventory_source` declares `name`
 * unique, so renaming a source to a name already in use is enough.
 *
 * This is a core defect and belongs upstream; the plugin is here because Nebula
 * owns the page and an admin losing their work is not something to inherit
 * quietly. It changes nothing on a successful save, and nothing on a failed
 * *create* — the only case it touches is the one core gets wrong.
 *
 * Pairs with {@see \Nebula\Theme\Model\DataProvider\SourceProvider},
 * which repopulates the form from the same session key core writes on failure,
 * so the edits survive the round trip too.
 */
class KeepFailedSourceSaveOnEdit
{
    public function __construct(
        private readonly RequestInterface $request,
        private readonly Session $session
    ) {
    }

    /**
     * @param \Magento\InventoryAdminUi\Controller\Adminhtml\Source\Save $subject
     * @param \Magento\Framework\Controller\ResultInterface $result
     * @return \Magento\Framework\Controller\ResultInterface
     * @SuppressWarnings(PHPMD.UnusedFormalParameter)
     */
    public function afterExecute(Save $subject, ResultInterface $result): ResultInterface
    {
        if (!$result instanceof Redirect) {
            return $result;
        }

        $general = (array) ($this->request->getPost('general') ?? []);
        $sourceCode = (string) ($general[SourceInterface::SOURCE_CODE] ?? '');

        // `id_field_name` is what tells an edit from a create — core's own gate
        // uses it for the same purpose, and Nebula's form posts it on edit only.
        if ($sourceCode === '' || !isset($general['id_field_name'])) {
            return $result;
        }

        // Core stashes the posted data on every failure path and on no success
        // path, so its presence *is* the failure signal. Read without clearing:
        // the edit page's provider consumes it to restore the admin's values.
        if ($this->session->getSourceFormData() === null) {
            return $result;
        }

        $result->setPath('inventory/source/edit', [
            SourceInterface::SOURCE_CODE => $sourceCode,
            '_current' => true,
        ]);

        return $result;
    }
}
