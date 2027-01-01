<?php

declare(strict_types=1);

namespace Nebula\ProductLabel\Block\Product;

use Magento\Catalog\Block\Product\AbstractProduct;
use Magento\Catalog\Block\Product\Context;
use Magento\Catalog\Model\Product;
use Magento\Framework\DataObject\IdentityInterface;
use Nebula\ProductLabel\Api\V1\Data\LabelInterface;
use Nebula\ProductLabel\Model\LabelImageSize;
use Nebula\ProductLabel\Model\Storefront\LabelResolver;

/**
 * The product page labels: over the gallery frame, or beside the name or price.
 *
 * Layout data `positions` names the positions one block draws. Without it the block draws every
 * position except the text ones, which their own blocks draw beside the product text.
 */
class Labels extends AbstractProduct implements IdentityInterface
{
    public function __construct(
        Context $context,
        private readonly LabelResolver $labelResolver,
        private readonly LabelImageSize $imageSize,
        array $data = []
    ) {
        parent::__construct($context, $data);
    }

    /**
     * The tag an automatic label's clean reaches, which the product page's own `cat_p_<id>` tag does not.
     *
     * @return string[]
     */
    public function getIdentities(): array
    {
        return [LabelInterface::CACHE_TAG];
    }

    /**
     * The current product's labels per position this block draws, in stacking order.
     *
     * @return array<string, list<array<string, mixed>>> per position, each label as LabelResolver::forProducts() gives it,
     *         an image label with the width, height and tall of LabelImageSize::of() when its file can be read
     */
    public function getLabelsByPosition(): array
    {
        $product = $this->getProduct();
        if (!$product instanceof Product || !$product->getId()) {
            return [];
        }

        $productId = (int) $product->getId();
        $labels = $this->labelResolver->forProducts([$product], LabelInterface::SURFACE_PDP)[$productId] ?? [];

        $positions = $this->getData('positions');
        $byPosition = [];
        foreach ($labels as $label) {
            $drawn = is_array($positions)
                ? in_array($label['position'], $positions, true)
                : !in_array($label['position'], LabelInterface::TEXT_POSITIONS, true);
            if ($drawn) {
                if ($label['image'] !== '') {
                    $label += $this->imageSize->of($label['image']) ?? [];
                }
                $byPosition[$label['position']][] = $label;
            }
        }

        return $byPosition;
    }
}
