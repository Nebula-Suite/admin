<?php

declare(strict_types=1);

namespace Nebula\LandingPage\Controller\Adminhtml\Page\Image;

use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Catalog\Model\ImageUploader;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\Controller\Result\JsonFactory;
use Magento\Framework\Controller\ResultInterface;

/**
 * Takes the share image into the tmp directory the moment it is picked. The page save moves it
 * out, so an upload the merchant abandons never reaches the served path.
 */
class Upload extends Action implements HttpPostActionInterface
{
    public const ADMIN_RESOURCE = 'Nebula_LandingPage::manage';

    public function __construct(
        Context $context,
        private readonly ImageUploader $uploader,
        private readonly JsonFactory $jsonFactory
    ) {
        parent::__construct($context);
    }

    public function execute(): ResultInterface
    {
        try {
            $result = $this->uploader->saveFileToTmpDir('og_image');
        } catch (\Exception $e) {
            $result = ['error' => $e->getMessage(), 'errorcode' => $e->getCode()];
        }

        return $this->jsonFactory->create()->setData($result);
    }
}
