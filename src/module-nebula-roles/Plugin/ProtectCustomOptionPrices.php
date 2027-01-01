<?php

declare(strict_types=1);

namespace Nebula\Roles\Plugin;

use Magento\Authorization\Model\UserContextInterface;
use Magento\Catalog\Api\Data\ProductCustomOptionInterface;
use Magento\Catalog\Api\ProductCustomOptionRepositoryInterface;
use Magento\Framework\Exception\AuthorizationException;
use Nebula\Form\Model\Field\FieldAclGuard;
use Nebula\Roles\Model\PriceRows;

/**
 * Asks for the price permission when one custom option is saved or deleted on its own. Core writes an
 * omitted option price as no price, so leaving it out counts as a change.
 */
class ProtectCustomOptionPrices
{
    public function __construct(
        private readonly FieldAclGuard $guard,
        private readonly UserContextInterface $userContext,
        private readonly PriceRows $priceRows
    ) {
    }

    /**
     * @return null
     * @throws AuthorizationException
     */
    public function beforeSave(
        ProductCustomOptionRepositoryInterface $subject,
        ProductCustomOptionInterface $option
    ): ?array {
        // Core refuses an option without a SKU.
        if ($this->isRestricted() && $option->getProductSku()) {
            $stored = $option->getOptionId()
                ? $this->stored($subject, $option->getProductSku(), $option->getOptionId())
                : [];

            if (!$this->priceRows->same($this->priceRows->customOptions([$option]), $stored)) {
                $this->refuse();
            }
        }

        return null;
    }

    /**
     * @return null
     * @throws AuthorizationException
     */
    public function beforeDeleteByIdentifier(
        ProductCustomOptionRepositoryInterface $subject,
        mixed $sku,
        mixed $optionId
    ): ?array {
        if ($this->isRestricted() && $this->priceRows->hasPrice($this->stored($subject, $sku, $optionId))) {
            $this->refuse();
        }

        return null;
    }

    /**
     * @return array<string, array{0: mixed, 1: string, 2: string}>
     */
    private function stored(ProductCustomOptionRepositoryInterface $subject, mixed $sku, mixed $optionId): array
    {
        return $this->priceRows->customOptions(array_filter(
            $subject->getList($sku),
            static fn (ProductCustomOptionInterface $option): bool => (int) $option->getOptionId() === (int) $optionId
        ));
    }

    private function isRestricted(): bool
    {
        return (bool) $this->userContext->getUserId() && !$this->guard->isEditable('price');
    }

    private function refuse(): never
    {
        throw new AuthorizationException(__('Not enough permissions to edit the product field "%1".', 'options'));
    }
}
