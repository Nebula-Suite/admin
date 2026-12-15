<?php

declare(strict_types=1);

namespace Nebula\Theme\Controller\Adminhtml\OrderCreate;

use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Backend\Model\Session\Quote as QuoteSession;
use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\Controller\Result\Json;
use Magento\Framework\Controller\Result\JsonFactory;
use Nebula\Theme\Model\OrderCreate\Configure\ProductConfiguration as Configuration;

/**
 * Nebula order-create: what the Configure dialog asks for each staged product, as JSON, in the quote's store.
 */
class ProductConfiguration extends Action implements HttpGetActionInterface
{
    public const ADMIN_RESOURCE = 'Magento_Sales::create';

    /** A picker stages a handful; the cap only bounds a hand-made request. */
    private const MAX_PRODUCTS = 50;

    /**
     * @param \Magento\Backend\App\Action\Context $context
     * @param \Magento\Framework\Controller\Result\JsonFactory $jsonFactory
     * @param \Magento\Backend\Model\Session\Quote $quoteSession
     * @param \Nebula\Theme\Model\OrderCreate\Configure\ProductConfiguration $configuration
     */
    public function __construct(
        Context $context,
        private readonly JsonFactory $jsonFactory,
        private readonly QuoteSession $quoteSession,
        private readonly Configuration $configuration
    ) {
        parent::__construct($context);
    }

    /**
     * @return \Magento\Framework\Controller\Result\Json
     */
    public function execute(): Json
    {
        $ids = array_slice(
            array_filter(array_map('intval', (array) $this->getRequest()->getParam('ids', [])), static fn (int $id): bool => $id > 0),
            0,
            self::MAX_PRODUCTS
        );

        return $this->jsonFactory->create()->setData([
            'products' => $this->configuration->describe($ids, $this->quoteSession->getStore()),
        ]);
    }
}
