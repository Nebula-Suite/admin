<?php

declare(strict_types=1);

namespace Nebula\Media\Controller\Adminhtml\Browser;

use Magento\Backend\App\Action;
use Magento\Framework\Controller\Result\Json;
use Magento\Framework\Controller\Result\JsonFactory;
use Magento\Framework\Exception\LocalizedException;
use Psr\Log\LoggerInterface;
use Nebula\Media\Model\ListingView;
use Nebula\Media\Model\MediaPicker;
use Throwable;

abstract class AbstractJson extends Action
{
    public const ADMIN_RESOURCE = 'Magento_Cms::media_gallery';

    public function __construct(
        Action\Context $context,
        protected readonly JsonFactory $resultJsonFactory,
        protected readonly MediaPicker $mediaPicker,
        private readonly LoggerInterface $logger
    ) {
        parent::__construct($context);
    }

    /**
     * @return array<string, mixed>
     */
    abstract protected function executeAction(): array;

    /**
     * The listing slice the client is currently looking at.
     *
     * Every mutation returns a rebuilt listing, and it has to describe the same page, page size
     * and search the user was on. Reading it here rather than in each action keeps the six
     * mutations from drifting apart on which parameter names they honour.
     */
    protected function listingView(): ListingView
    {
        return ListingView::fromRequest($this->getRequest());
    }

    public function execute(): Json
    {
        $resultJson = $this->resultJsonFactory->create();

        try {
            return $resultJson->setData([
                'success' => true,
                'data' => $this->executeAction(),
            ]);
        } catch (LocalizedException $exception) {
            $resultJson->setHttpResponseCode(400);

            return $resultJson->setData([
                'success' => false,
                'message' => $exception->getMessage(),
            ]);
        } catch (Throwable $exception) {
            $this->logger->critical($exception);
            $resultJson->setHttpResponseCode(500);

            return $resultJson->setData([
                'success' => false,
                'message' => __('An unexpected media error occurred.'),
            ]);
        }
    }
}
