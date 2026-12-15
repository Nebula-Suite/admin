<?php

declare(strict_types=1);

namespace Nebula\Theme\Model\Product\SaveGuard;

use Magento\Catalog\Api\Data\ProductInterface;
use Magento\Catalog\Model\ResourceModel\Product as ProductResource;
use Magento\Framework\App\Request\Http;

/**
 * Keeps a grouped product's children when the grouped section did not render.
 *
 * Without `links[associated]` core's grouped link plugin builds an empty list and the link save handler deletes
 * every child.
 */
class GroupedLinks implements SectionPreserverInterface
{
    private const TYPE = 'grouped';
    private const LINK_TYPE = 'associated';

    public function __construct(
        private readonly ProductResource $productResource
    ) {
    }

    /**
     * @param \Magento\Catalog\Api\Data\ProductInterface $stored
     * @param \Magento\Framework\App\Request\Http $request
     * @return void
     */
    public function preserve(ProductInterface $stored, Http $request): void
    {
        $links = (array) ($request->getPost('links') ?? []);
        if ($stored->getTypeId() !== self::TYPE || array_key_exists(self::LINK_TYPE, $links)) {
            return;
        }

        $children = array_values(array_filter(
            (array) $stored->getProductLinks(),
            static fn ($link) => $link->getLinkType() === self::LINK_TYPE
        ));
        if ($children === []) {
            return;
        }

        $ids = $this->productResource->getProductsIdsBySkus(
            array_map(static fn ($link) => (string) $link->getLinkedProductSku(), $children)
        );

        $rows = [];
        foreach ($children as $link) {
            $sku = (string) $link->getLinkedProductSku();
            if (!isset($ids[$sku])) {
                continue;
            }
            $rows[] = [
                'id' => (string) $ids[$sku],
                'qty' => (string) ($link->getExtensionAttributes()?->getQty() ?? 0),
                'position' => (string) (int) $link->getPosition(),
            ];
        }

        $links[self::LINK_TYPE] = $rows;
        $request->setPostValue('links', $links);
    }
}
