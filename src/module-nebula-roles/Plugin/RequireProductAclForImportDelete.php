<?php

declare(strict_types=1);

namespace Nebula\Roles\Plugin;

use Magento\CatalogImportExport\Model\Import\Product as ImportProduct;
use Magento\Framework\AuthorizationInterface;
use Magento\ImportExport\Model\Import;

/**
 * Import with behavior Delete removes products by SKU for anyone who may import, and Replace deletes
 * and recreates every existing SKU in the file.
 *
 * Deleting a product in the catalog needs Magento_Catalog::products (core's Delete and MassDelete
 * controllers), so the import must ask for the same thing. Without it every row fails validation,
 * and Magento does not run an import that failed validation, so nothing is deleted.
 *
 * Bound to adminhtml only, like ProtectProductImport: CLI and cron have no admin to authorise.
 */
class RequireProductAclForImportDelete
{
    private const RESOURCE = 'Magento_Catalog::products';
    private const ERROR_CODE = 'nebulaRolesImportDeleteDenied';

    public function __construct(private readonly AuthorizationInterface $authorization)
    {
    }

    /**
     * @param ImportProduct $subject
     * @param bool $result whether core validation passed this row
     * @param array<string, mixed> $rowData
     * @param int $rowNum
     * @return bool
     */
    public function afterValidateRow(ImportProduct $subject, bool $result, array $rowData, $rowNum): bool
    {
        if (!$result || !in_array($subject->getBehavior(), [Import::BEHAVIOR_DELETE, Import::BEHAVIOR_REPLACE], true)) {
            return $result;
        }

        if ($this->authorization->isAllowed(self::RESOURCE)) {
            return true;
        }

        $subject->addRowError(
            self::ERROR_CODE,
            (int) $rowNum,
            'sku',
            (string) __('Not enough permissions to delete products.')
        );

        return false;
    }
}
