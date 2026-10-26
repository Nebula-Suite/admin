<?php

declare(strict_types=1);

namespace Nebula\ProductLabel\Controller\Adminhtml\Label\Image;

use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Catalog\Model\ImageUploader;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\Controller\Result\JsonFactory;
use Magento\Framework\Controller\ResultInterface;

/**
 * Takes a label image into the tmp directory the moment it is picked. The label save moves it out,
 * so an upload the merchant abandons never reaches the served path.
 */
class Upload extends Action implements HttpPostActionInterface
{
    public const ADMIN_RESOURCE = 'Nebula_ProductLabel::manage';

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
            $result = $this->uploader->saveFileToTmpDir('image');
        } catch (\Exception $e) {
            $result = ['error' => $e->getMessage(), 'errorcode' => $e->getCode()];
        }

        return $this->jsonFactory->create()->setData($result);
    }
}
