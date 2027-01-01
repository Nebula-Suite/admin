<?php

declare(strict_types=1);

namespace Nebula\Roles\Model;

use Magento\Authorization\Model\UserContextInterface;
use Magento\Bundle\Api\ProductLinkManagementInterface;
use Magento\Framework\Exception\AuthorizationException;
use Nebula\Form\Model\Field\FieldAclGuard;

/**
 * Compares bundle items that are written one by one with the items the bundle holds.
 */
class BundleItemPriceCheck
{
    public function __construct(
        private readonly FieldAclGuard $guard,
        private readonly UserContextInterface $userContext,
        private readonly ProductLinkManagementInterface $linkManagement,
        private readonly PriceRows $priceRows
    ) {
    }

    /**
     * @param object[] $links bundle links; their interface leaves out that an unsent price is null
     * @throws AuthorizationException
     */
    public function assertUnchanged(string $sku, array $links): void
    {
        if ($links === [] || !$this->isRestricted()) {
            return;
        }

        /** @var array<int, object> $stored */
        $stored = [];
        foreach ($this->linkManagement->getChildren($sku) as $link) {
            $stored[(int) $link->getId()] = $link;
        }

        foreach ($links as $link) {
            $current = $stored[(int) $link->getId()] ?? null;
            $new = clone $link;

            // Core keeps the stored value of a field that is not sent.
            if ($current !== null) {
                $new->setPrice($link->getPrice() ?? $current->getPrice());
                $new->setPriceType($link->getPriceType() ?? $current->getPriceType());
            }

            $old = $current === null ? [] : $this->priceRows->bundleItem($current);
            if (!$this->priceRows->same($this->priceRows->bundleItem($new), $old)) {
                $this->refuse();
            }
        }
    }

    /**
     * @param string|null $childSku null for every item in the option
     * @throws AuthorizationException
     */
    public function assertRemovable(string $sku, int $optionId, ?string $childSku = null): void
    {
        if (!$this->isRestricted()) {
            return;
        }

        foreach ($this->linkManagement->getChildren($sku, $optionId) as $link) {
            if (
                ($childSku === null || strcasecmp((string) $link->getSku(), $childSku) === 0)
                && $this->priceRows->hasPrice($this->priceRows->bundleItem($link))
            ) {
                $this->refuse();
            }
        }
    }

    private function isRestricted(): bool
    {
        return (bool) $this->userContext->getUserId() && !$this->guard->isEditable('price');
    }

    private function refuse(): never
    {
        throw new AuthorizationException(
            __('Not enough permissions to edit the product field "%1".', 'bundle_selections')
        );
    }
}
