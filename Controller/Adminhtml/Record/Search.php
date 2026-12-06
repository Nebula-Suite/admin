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
 * GET nebulaemail/record/search?entityType=&q=&store=&status=
 *
 * Backs the shared record picker (`snippet/record_selector.phtml`): a small,
 * read-only, capped search per supported entity type, delegated to
 * {@see RecordFinder}. An unrecognized or missing `entityType` returns an empty
 * result rather than erroring, so the picker can simply hide itself.
 *
 * Response shape:
 * `{"items": [RecordRow…], "total": int, "suggestions": [{key, label, row}], "filters": {"stores": [{value, label}], "statuses": [{value, label}]}}`.
 * Each row keeps `id` (the entity id the preview loads) and `label`, and adds the columns the
 * picker shows; see RecordFinder's RecordRow. `suggestions` holds one record per edge case (guest,
 * discount, many items), only for an unfiltered search with an empty query. The filters travel with every answer so a host that
 * renders the snippet needs no extra wiring to offer them.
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
        $request = $this->getRequest();
        $entityType = (string) $request->getParam('entityType', '');
        $query = trim((string) $request->getParam('q', ''));
        $storeId = max(0, (int) $request->getParam('store', 0));
        $status = trim((string) $request->getParam('status', ''));

        // Searching real customer/sales records needs that entity's ACL, not just
        // Magento_Email::template — an unauthorised caller gets an empty result.
        $acl = $this->entityTypes->aclResource($entityType);
        if ($acl !== null && !$this->_authorization->isAllowed($acl)) {
            return $this->resultJsonFactory->create()->setData([
                'items' => [],
                'total' => 0,
                'suggestions' => [],
                'filters' => ['stores' => [], 'statuses' => []],
            ]);
        }

        $found = $this->recordFinder->find($entityType, $query, RecordFinder::LIMIT, $storeId, $status);

        return $this->resultJsonFactory->create()->setData([
            'items' => $found['items'],
            'total' => $found['total'],
            'suggestions' => $query === '' && $status === ''
                ? $this->recordFinder->suggestions($entityType, $storeId)
                : [],
            'filters' => $this->recordFinder->filters($entityType),
        ]);
    }
}
