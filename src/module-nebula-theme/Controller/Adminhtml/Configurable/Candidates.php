<?php

declare(strict_types=1);

namespace Nebula\Theme\Controller\Adminhtml\Configurable;

use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\Controller\Result\Json;
use Magento\Framework\Controller\Result\JsonFactory;
use Nebula\Theme\Model\Product\ConfigurableCandidates;

/**
 * Search for products the variations editor can link to a configurable by hand.
 *
 * GET `nebula/configurable/candidates?attributes[]=93&attributes[]=144&q=hoodie&exclude=68,101`
 */
class Candidates extends Action implements HttpGetActionInterface
{
    public const ADMIN_RESOURCE = 'Magento_Catalog::products';

    public function __construct(
        Context $context,
        private readonly JsonFactory $jsonFactory,
        private readonly ConfigurableCandidates $candidates
    ) {
        parent::__construct($context);
    }

    /**
     * @return Json
     */
    public function execute(): Json
    {
        $request = $this->getRequest();
        $attributeIds = array_values(array_filter(array_map('intval', (array) $request->getParam('attributes', []))));
        $exclude = array_values(array_filter(array_map('intval', explode(',', (string) $request->getParam('exclude', '')))));

        return $this->jsonFactory->create()->setData([
            'items' => $this->candidates->search($attributeIds, (string) $request->getParam('q', ''), $exclude),
        ]);
    }
}
