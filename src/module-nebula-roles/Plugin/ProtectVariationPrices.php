<?php

declare(strict_types=1);

namespace Nebula\Roles\Plugin;

use Magento\Catalog\Api\ProductRepositoryInterface;
use Magento\Catalog\Controller\Adminhtml\Product\Initialization\Helper;
use Magento\Catalog\Model\Product;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\Exception\AuthorizationException;
use Nebula\Form\Model\Field\FieldAclGuard;
use Nebula\Roles\Model\ValueComparator;

/**
 * Asks for the price permission on the prices posted by the variations editor.
 *
 * Core saves each variation on the model while it initializes the configurable product, so the
 * check has to run before that and has to read the request.
 */
class ProtectVariationPrices
{
    public function __construct(
        private readonly FieldAclGuard $guard,
        private readonly ProductRepositoryInterface $productRepository,
        private readonly RequestInterface $request
    ) {
    }

    /**
     * @param Helper $subject
     * @param Product $product the configurable product as stored
     * @return null
     * @throws AuthorizationException
     */
    public function beforeInitialize(Helper $subject, Product $product): ?array
    {
        if ($this->guard->isEditable('price')) {
            return null;
        }

        $rows = json_decode((string) $this->request->getParam('configurable-matrix-serialized', '[]'), true);

        foreach (is_array($rows) ? $rows : [] as $row) {
            if (isset($row['price']) && $this->changesPrice($row, $product)) {
                throw new AuthorizationException(
                    __('Not enough permissions to edit the product field "%1".', 'price')
                );
            }
        }

        return null;
    }

    /**
     * A new variation may carry no price or the configurable product's own, which core copies anyway.
     *
     * @param array<string, mixed> $row
     */
    private function changesPrice(array $row, Product $parent): bool
    {
        if (!empty($row['newProduct'])) {
            return $row['price'] !== '' && !ValueComparator::same($row['price'], $parent->getData('price'));
        }

        if (empty($row['was_changed'])) {
            return false;
        }

        $stored = $this->productRepository->getById(
            (int) ($row['id'] ?? 0),
            false,
            (int) $this->request->getParam('store', 0)
        );

        return !ValueComparator::same($row['price'], $stored->getData('price'));
    }
}
