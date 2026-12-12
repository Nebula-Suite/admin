<?php

declare(strict_types=1);

namespace Nebula\Theme\Plugin\Bundle;

use Magento\Bundle\Api\Data\OptionInterface;
use Magento\Bundle\Model\Option\SaveAction;
use Magento\Catalog\Api\Data\ProductInterface;
use Magento\Framework\DataObject;
use Nebula\Theme\Model\Bundle\OptionContent;

/**
 * Saves each bundle option's description, picture and view once core has saved the option.
 *
 * Core's bundle helper builds every option object from its whole posted array, so the builder's
 * `nebula_description`, `nebula_image` and `nebula_view` ride on the same object that receives the option's id
 * here, new options included. Nothing is matched by position. An option that did not post a key
 * (a REST save, an import) leaves that part of its content alone.
 */
class SaveOptionContent
{
    public function __construct(
        private readonly OptionContent $content
    ) {
    }

    /**
     * @param SaveAction $subject
     * @param mixed $result
     * @param ProductInterface $bundleProduct
     * @param OptionInterface[] $options
     * @return mixed
     */
    public function afterSaveBulk(SaveAction $subject, mixed $result, ProductInterface $bundleProduct, array $options): mixed
    {
        $storeId = (int) $bundleProduct->getStoreId();
        foreach ($options as $option) {
            if (!$option instanceof DataObject || !$option->getOptionId()) {
                continue;
            }
            $description = $option->hasData('nebula_description') ? (string) $option->getData('nebula_description') : null;
            $image = $option->hasData('nebula_image') ? (string) $option->getData('nebula_image') : null;
            $view = $option->hasData('nebula_view') ? (string) $option->getData('nebula_view') : null;
            if ($description !== null || $image !== null || $view !== null) {
                $this->content->write((int) $option->getOptionId(), $storeId, $description, $image, $view);
            }
        }
        return $result;
    }
}
