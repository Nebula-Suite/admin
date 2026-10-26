<?php

declare(strict_types=1);

namespace Nebula\Grid\Controller\Adminhtml\GridEdit;

use Magento\Backend\App\Action;
use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\Controller\Result\JsonFactory;
use Magento\Framework\View\LayoutFactory;
use Psr\Log\LoggerInterface;
use Nebula\Component\Api\V1\DefinitionResolverInterface;
use Nebula\Component\Model\Authorization\DefinitionAccessControl;
use Nebula\Form\Block\Form as NebulaForm;
use Nebula\Grid\Block\Grid as GridBlock;
use Nebula\Grid\Model\InlineEdit\QuickEditDefinitionBuilder;

/**
 * Renders the quick-edit drawer's body for one row.
 *
 * It builds a form definition out of the grid's `editable` block and hands it to
 * {@see NebulaForm} through `inline_definition`, so the drawer gets the whole
 * form field layer without owning any of it. Same shape as
 * {@see \Nebula\Grid\Controller\Adminhtml\Grid\Data}, which already
 * renders a block to HTML and returns it as JSON.
 *
 * The row id reaches the form through the request: the synthetic definition
 * declares `identifierParam: row_id`, and `Block\Form::getEntityId()` reads that
 * param straight off the request. Nothing has to be threaded through by hand.
 */
class Panel extends Action implements HttpGetActionInterface
{
    public function __construct(
        Action\Context $context,
        private readonly JsonFactory $jsonFactory,
        private readonly LayoutFactory $layoutFactory,
        private readonly DefinitionResolverInterface $definitionResolver,
        private readonly DefinitionAccessControl $definitionAccessControl,
        private readonly QuickEditDefinitionBuilder $definitionBuilder,
        private readonly LoggerInterface $logger
    ) {
        parent::__construct($context);
    }

    public function execute(): \Magento\Framework\Controller\Result\Json
    {
        $result = $this->jsonFactory->create();
        $gridId = (string) $this->getRequest()->getParam('grid_id', '');
        $rowId = (string) $this->getRequest()->getParam(QuickEditDefinitionBuilder::ROW_ID_PARAM, '');

        if ($gridId === '' || $rowId === '') {
            return $result->setData(['success' => false, 'message' => 'Malformed request.']);
        }

        try {
            $gridDefinition = $this->definitionResolver->resolve('grid', $gridId);

            $layout = $this->layoutFactory->create();

            // The grid block is the one that already knows which columns are
            // editable and how their options resolve, so the rules live in one
            // place rather than being re-derived here.
            /** @var GridBlock $grid */
            $grid = $layout->createBlock(GridBlock::class);
            $grid->setData('grid_id', $gridId);

            $definition = $this->definitionBuilder->build(
                $gridDefinition,
                $grid->getEditableColumns(),
                $grid->getColumns()
            );

            if ($definition['fieldsets']['general']['fields'] === []) {
                return $result->setData(['success' => false, 'message' => 'Nothing on this row is editable.']);
            }

            /** @var NebulaForm $form */
            $form = $layout->createBlock(NebulaForm::class);
            $form->setData('inline_definition', $definition);

            return $result->setData([
                'success' => true,
                'html' => $form->toHtml(),
            ]);
        } catch (\Throwable $e) {
            $this->logger->error('Nebula GridEdit/Panel failed: ' . $e->getMessage(), [
                'exception' => $e,
                'grid_id' => $gridId,
                'row_id' => $rowId,
            ]);

            return $result->setData([
                'success' => false,
                'message' => 'Could not open the editor. Check the admin error log.',
            ]);
        }
    }

    /**
     * The same pair {@see Save} demands: the grid's read acl *and* its write
     * acl. Opening an editor for a row you may not write is a promise the save
     * would then refuse, so both are required to get this far.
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

            return $writeAcl !== ''
                && $this->definitionAccessControl->isAllowed(['id' => $gridId, 'acl' => $writeAcl]);
        } catch (\Exception) {
            return false;
        }
    }
}
