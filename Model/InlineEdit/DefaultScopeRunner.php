<?php

declare(strict_types=1);

namespace Nebula\Grid\Model\InlineEdit;

use Magento\Store\Model\Store;
use Magento\Store\Model\StoreManagerInterface;

/**
 * Runs an operation in the default (store 0) scope and puts the previous scope
 * back afterwards.
 *
 * This exists as its own class because two callers need the same rule and it is
 * the rule that caused the worst bug in this feature's history. In adminhtml the
 * current store resolves to the default *storefront* store (id 1), not the admin
 * store, so a repository whose `getById()` takes an implicit store —
 * `ProductRepositoryInterface` does — hands back a store-scoped entity. Reading
 * one shows store-1 values; saving one writes store-scoped *overrides* rather
 * than changing the value the grid displays.
 *
 * Measured on the product grid before this rule existed: renaming a product and
 * setting it Disabled left `name` and `status` untouched at store 0 and created
 * store-1 rows instead, plus three unrequested overrides for `image`,
 * `small_image` and `thumbnail` that the save dragged along. The request
 * returned 200, the toast said saved, and the grid still showed the old values.
 * A silent write to the wrong scope is worse than a failed one, because nothing
 * invites anyone to look.
 *
 * The grid renders default-scope values and has no store switcher, so the only
 * scope it can honestly read or write is the one it displays. Per-scope editing
 * needs a scope control in the UI first.
 *
 * Both the reader ({@see RowFormDataProvider}) and the writer ({@see RowEditor})
 * go through here, so the panel cannot show one scope and save another.
 */
class DefaultScopeRunner
{
    public function __construct(private readonly StoreManagerInterface $storeManager)
    {
    }

    /**
     * @template T
     * @param callable(): T $operation
     * @return T
     */
    public function run(callable $operation): mixed
    {
        $previous = $this->storeManager->getStore()->getId();

        try {
            $this->storeManager->setCurrentStore(Store::DEFAULT_STORE_ID);

            return $operation();
        } finally {
            $this->storeManager->setCurrentStore($previous);
        }
    }
}
