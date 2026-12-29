<?php

declare(strict_types=1);

namespace Nebula\Theme\Plugin\Catalog;

use Magento\Catalog\Controller\Adminhtml\Product\Save;
use Magento\Framework\Message\ManagerInterface;
use Nebula\Theme\Model\Product\RefusedNewProduct;

/**
 * Tells the merchant to upload the pictures again when a new product was refused before core had stored them.
 *
 * Core drops them from the input it keeps, so only the request still says they were posted.
 */
class NoticeLostProductPictures
{
    public function __construct(
        private readonly RefusedNewProduct $refusedNewProduct,
        private readonly ManagerInterface $messageManager
    ) {
    }

    /**
     * @param Save $subject
     * @param mixed $result
     * @return mixed
     */
    public function afterExecute(Save $subject, mixed $result): mixed
    {
        $product = (array) $subject->getRequest()->getPostValue('product', []);
        $images = $product['media_gallery']['images'] ?? null;

        if (is_array($images) && $this->refusedNewProduct->losesPictures($images)) {
            $this->messageManager->addNoticeMessage(
                (string) __('Some pictures were not kept. Upload them again before you save.')
            );
        }

        return $result;
    }
}
