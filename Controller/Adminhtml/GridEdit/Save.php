<?php

declare(strict_types=1);

namespace Nebula\Grid\Controller\Adminhtml\GridEdit;

use Magento\Backend\App\Action;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\Controller\Result\JsonFactory;
use Psr\Log\LoggerInterface;
use Nebula\Component\Api\V1\DefinitionResolverInterface;
use Nebula\Component\Model\Authorization\DefinitionAccessControl;
use Nebula\Grid\Model\InlineEdit\RowEditor;
use Nebula\Grid\Model\InlineEdit\RowEditorException;

/**
 * Saves one inline row edit.
 *
 * Thin on purpose: every rule about what may be written lives in
 * {@see RowEditor}, so it can be tested without a request and cannot be
 * half-reimplemented here.
 */
class Save extends Action implements HttpPostActionInterface
{
    public function __construct(
        Action\Context $context,
        private readonly JsonFactory $jsonFactory,
        private readonly RowEditor $rowEditor,
        private readonly DefinitionResolverInterface $definitionResolver,
        private readonly DefinitionAccessControl $definitionAccessControl,
        private readonly LoggerInterface $logger
    ) {
        parent::__construct($context);
    }

    public function execute(): \Magento\Framework\Controller\Result\Json
    {
        $result = $this->jsonFactory->create();
        $request = $this->getRequest();

        $gridId = (string) $request->getParam('grid_id', '');
        $rowId = (string) $request->getParam('row_id', '');
        $data = json_decode((string) $request->getParam('data', ''), true);

        if ($gridId === '' || $rowId === '' || !is_array($data)) {
            return $result->setData(['success' => false, 'message' => 'Malformed request.']);
        }

        try {
            $values = $this->rowEditor->apply($gridId, $rowId, $data);

            return $result->setData(['success' => true, 'values' => $values]);
        } catch (RowEditorException $e) {
            // Already written for the admin who typed the value.
            return $result->setData([
                'success' => false,
                'message' => $e->getMessage(),
                'errors' => $e->getFieldErrors(),
            ]);
        } catch (\Throwable $e) {
            $this->logger->error('Nebula GridEdit/Save failed: ' . $e->getMessage(), [
                'exception' => $e,
                'grid_id' => $gridId,
                'row_id' => $rowId,
            ]);

            return $result->setData([
                'success' => false,
                'message' => 'Could not save the row. Check the admin error log.',
            ]);
        }
    }

    /**
     * Both resources, not either: you must be allowed to see the grid at all
     * *and* to write its rows. RowEditor re-checks the write resource, so a
     * future caller that skips this hook still cannot get past it.
     *
     * Magento backend ACL hook — the leading underscore is required by the
     * \Magento\Backend\App\AbstractAction contract.
     */
    // phpcs:ignore PSR2.Methods.MethodDeclaration.Underscore
    protected function _isAllowed(): bool
    {
        try {
            $gridId = (string) $this->getRequest()->getParam('grid_id', '');
            $definition = $this->definitionResolver->resolve('grid', $gridId);

            if (!$this->definitionAccessControl->isAllowed($definition)) {
                return false;
            }

            $writeAcl = (string) ($definition['editable']['acl'] ?? '');

            // Default-deny: an `editable` block with no acl is not editable.
            return $writeAcl !== ''
                && $this->definitionAccessControl->isAllowed(['id' => $gridId, 'acl' => $writeAcl]);
        } catch (\Exception) {
            return false;
        }
    }
}
