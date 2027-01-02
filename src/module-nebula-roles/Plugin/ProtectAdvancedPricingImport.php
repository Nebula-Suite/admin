<?php

declare(strict_types=1);

namespace Nebula\Roles\Plugin;

use Magento\AdvancedPricingImportExport\Model\Import\AdvancedPricing;
use Nebula\Form\Model\Field\FieldAclGuard;
use Nebula\Roles\Model\ActingUser;

/**
 * Refuses every row of an Advanced Pricing import for a role without the price permission: the file holds only prices.
 */
class ProtectAdvancedPricingImport
{
    private const ERROR_CODE = 'nebulaRolesPricePermission';

    public function __construct(
        private readonly FieldAclGuard $guard,
        private readonly ActingUser $actingUser
    ) {
    }

    /**
     * @param AdvancedPricing $subject
     * @param bool $result whether core validation passed this row
     * @param array<string, mixed> $rowData
     * @param int $rowNum
     * @return bool
     */
    public function afterValidateRow(AdvancedPricing $subject, bool $result, array $rowData, $rowNum): bool
    {
        if (!$result || $this->actingUser->getUserId() === null || $this->guard->isEditable('price')) {
            return $result;
        }

        $subject->addRowError(
            self::ERROR_CODE,
            (int) $rowNum,
            null,
            (string) __('Your role does not allow changing product prices.')
        );

        return false;
    }
}
