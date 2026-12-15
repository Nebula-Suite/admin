<?php

declare(strict_types=1);

namespace Nebula\Roles\Plugin;

use Magento\Catalog\Model\ResourceModel\Product as ProductResource;
use Magento\CatalogImportExport\Model\Import\Product as ImportProduct;
use Magento\CatalogInventory\Api\StockRegistryInterface;
use Magento\ImportExport\Model\Import;
use Nebula\Form\Model\Field\FieldAclGuard;
use Nebula\Roles\Model\ValueComparator;

/**
 * Field-level product ACL for System > Data Transfer > Import.
 *
 * The import writes with direct SQL, so neither the repository plugin nor the form helper plugin
 * ever sees it. Validation is the only place a row can be refused with a per-row error before
 * anything is written, and Magento does not run an import whose validation failed.
 *
 * Same rule as ProtectProductAttributes: diff, never strip. A column that is absent or blank, or a
 * value equal to the stored one, is not a change. Except under Replace, which wipes what it omits. A new product with a protected value is.
 *
 * Bound to adminhtml only. A CLI import has no admin to authorise, see etc/adminhtml/di.xml.
 */
class ProtectProductImport
{
    private const ERROR_CODE = 'nebulaRolesProtectedField';

    public function __construct(
        private readonly FieldAclGuard $guard,
        private readonly ProductResource $productResource,
        private readonly StockRegistryInterface $stockRegistry
    ) {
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
        if (!$result) {
            return false;
        }

        $protected = $this->guard->getUneditableAttributes();
        $sku = trim((string) ($rowData['sku'] ?? ''));

        if ($protected === [] || $sku === '') {
            return true;
        }

        $replace = $subject->getBehavior() === Import::BEHAVIOR_REPLACE;
        $changed = $this->changedAttributes($sku, $this->submittedValues($rowData, $protected, $replace));

        if ($changed === []) {
            return true;
        }

        $subject->addRowError(
            self::ERROR_CODE,
            (int) $rowNum,
            $changed[0],
            (string) __('Not enough permissions to change the product field "%1".', implode(', ', $changed))
        );

        return false;
    }

    /**
     * The value the row ends up with for each protected attribute, resolved as core does: codes are
     * lowercased and additional_attributes overrides the column of the same name.
     *
     * Replace deletes and recreates the product, so there a blank or absent column is a real value
     * (empty) and is kept. Otherwise blank means not submitted and is dropped.
     *
     * @param array<string, mixed> $rowData
     * @param array<int, string> $protected
     * @return array<string, string>
     */
    private function submittedValues(array $rowData, array $protected, bool $replace): array
    {
        $values = [];

        foreach ($rowData as $code => $value) {
            if (is_scalar($value)) {
                $values[strtolower((string) $code)] = trim((string) $value);
            }
        }

        foreach (explode(',', (string) ($rowData['additional_attributes'] ?? '')) as $pair) {
            [$code, $value] = array_pad(explode('=', $pair, 2), 2, '');
            $values[strtolower(trim($code))] = trim($value);
        }

        $effective = [];
        foreach ($protected as $code) {
            $value = $values[strtolower($code)] ?? '';
            if ($replace || $value !== '') {
                $effective[$code] = $value;
            }
        }

        return $effective;
    }

    /**
     * @param array<string, string> $submitted
     * @return array<int, string> attribute codes whose stored value differs, in submitted order
     */
    private function changedAttributes(string $sku, array $submitted): array
    {
        if ($submitted === []) {
            return [];
        }

        $stored = $this->storedValues($sku, array_keys($submitted));

        if ($stored === null) {
            return array_keys(array_filter($submitted, static fn (string $value): bool => $value !== ''));
        }

        return array_keys(array_filter(
            $submitted,
            static fn (string $value, string $code): bool => !ValueComparator::same($value, $stored[$code] ?? null),
            ARRAY_FILTER_USE_BOTH
        ));
    }

    /**
     * @param array<int, string> $codes
     * @return array<string, mixed>|null null when the product does not exist yet
     */
    private function storedValues(string $sku, array $codes): ?array
    {
        $id = $this->productResource->getIdBySku($sku);

        if (!$id) {
            return null;
        }

        $stock = array_intersect($codes, ['qty', 'is_in_stock']);
        $eav = array_values(array_diff($codes, $stock));
        $values = [];

        if ($eav !== []) {
            $raw = $this->productResource->getAttributeRawValue((int) $id, $eav, 0);
            $values = is_array($raw) ? $raw : [];
        }

        if ($stock !== []) {
            $item = $this->stockRegistry->getStockItemBySku($sku);
            $values['qty'] = $item->getQty();
            $values['is_in_stock'] = $item->getIsInStock();
        }

        return $values;
    }
}
