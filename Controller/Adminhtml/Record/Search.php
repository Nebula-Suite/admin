<?php

declare(strict_types=1);

namespace Nebula\EmailTemplateEditor\Controller\Adminhtml\Record;

use Magento\Backend\App\Action;
use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\Controller\Result\Json;
use Magento\Framework\Controller\Result\JsonFactory;
use Nebula\EmailTemplateEditor\Model\EntityType\TemplateEntityTypes;
use Nebula\EmailTemplateEditor\Model\Record\RecordFinder;

/**
 * GET nebulaemail/record/search?entityType=&q=
 *
 * Backs the editor's "load from record" picker (`varsMode=record`): a small,
 * read-only, capped search per supported entity type, delegated to
 * {@see RecordFinder}. An unrecognized or missing `entityType` returns an empty
 * result rather than erroring, so the picker can simply hide itself.
 *
 * Response shape: `{"items": [{"id": string, "label": string}]}`.
 */
class Search extends Action implements HttpGetActionInterface
{
    public const ADMIN_RESOURCE = 'Magento_Email::template';

    public function __construct(
        Action\Context $context,
        private readonly JsonFactory $resultJsonFactory,
        private readonly RecordFinder $recordFinder,
        private readonly TemplateEntityTypes $entityTypes
    ) {
        parent::__construct($context);
    }

    public function execute(): Json
    {
        $entityType = (string) $this->getRequest()->getParam('entityType', '');
        $query = trim((string) $this->getRequest()->getParam('q', ''));

        // Searching real customer/sales records needs that entity's ACL, not just
        // Magento_Email::template — an unauthorised caller gets an empty result.
        $acl = $this->entityTypes->aclResource($entityType);
        if ($acl !== null && !$this->_authorization->isAllowed($acl)) {
            return $this->resultJsonFactory->create()->setData(['items' => []]);
        }

        return $this->resultJsonFactory->create()->setData([
            'items' => $this->recordFinder->search($entityType, $query),
        ]);
    }
}
