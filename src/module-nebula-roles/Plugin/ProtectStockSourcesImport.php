<?php

declare(strict_types=1);

namespace Nebula\Roles\Plugin;

use Magento\Framework\AuthorizationInterface;
use Magento\InventoryImportExport\Model\Import\Sources;
use Nebula\Roles\Model\StockValues;

/**
 * Refuses every row of a Stock Sources import for a role without the inventory permission: the file holds only stock.
 */
class ProtectStockSourcesImport
{
    private const ERROR_CODE = 'nebulaRolesInventoryPermission';

    public function __construct(
        private readonly AuthorizationInterface $authorization
    ) {
    }

    /**
     * @param Sources $subject
     * @param bool $result whether core validation passed this row
     * @param array<string, mixed> $rowData
     * @param int $rowNum
     * @return bool
     */
    public function afterValidateRow(Sources $subject, bool $result, array $rowData, $rowNum): bool
    {
        if (!$result || $this->authorization->isAllowed(StockValues::RESOURCE)) {
            return $result;
        }

        $subject->addRowError(
            self::ERROR_CODE,
            (int) $rowNum,
            null,
            (string) __('Your role does not allow changing product inventory.')
        );

        return false;
    }
}
