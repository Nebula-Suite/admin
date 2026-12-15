<?php

declare(strict_types=1);

namespace Nebula\EmailTemplateEditor\Model\Vars;

/**
 * Builds the "real record" preview vars for one email entity type (order,
 * invoice, shipment, ...). Implementations mirror the var array the matching
 * Magento sender passes to `Template::setVars()`, so a preview built from a
 * real record renders the same way the actual transactional email would.
 */
interface VarBuilderInterface
{
    /**
     * @param string $recordId The record's entity id, as a string (e.g. an order id).
     * @param int $storeId The store view the preview is currently rendering under.
     * @return array<string, mixed> Empty when the record cannot be found or loaded.
     */
    public function build(string $recordId, int $storeId): array;
}
