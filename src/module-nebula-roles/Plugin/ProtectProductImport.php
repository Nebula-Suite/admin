<?php

declare(strict_types=1);

namespace Nebula\Roles\Plugin;

use Magento\Catalog\Model\ResourceModel\Product as ProductResource;
use Magento\CatalogImportExport\Model\Import\Product as ImportProduct;
use Magento\CatalogInventory\Api\StockRegistryInterface;
use Magento\ImportExport\Model\Import;
use Nebula\Form\Model\Field\FieldAclGuard;
use Nebula\Roles\Model\StockValues;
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
    private const ADDITIONAL_ATTRIBUTES = 'additional_attributes';

    /** @var \WeakMap<ImportProduct, array<string, array<string, mixed>|null>> stored values by SKU, per running Replace */
    private \WeakMap $replacing;

    public function __construct(
        private readonly FieldAclGuard $guard,
        private readonly ProductResource $productResource,
        private readonly StockRegistryInterface $stockRegistry
    ) {
        $this->replacing = new \WeakMap();
    }

    /**
     * Replace deletes the products and then validates every row again. Each row must still be compared with
     * the values from before the delete, or an unchanged price counts as new and the product is not put back.
     */
    public function aroundImportData(ImportProduct $subject, callable $proceed): mixed
    {
        if ($subject->getBehavior() !== Import::BEHAVIOR_REPLACE) {
            return $proceed();
        }

        $this->replacing[$subject] = [];

        try {
            return $proceed();
        } finally {
            unset($this->replacing[$subject]);
        }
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

        $written = $this->readAsCore($subject, $rowData);

        if ($written === null) {
            $subject->addRowError(
                self::ERROR_CODE,
                (int) $rowNum,
                self::ADDITIONAL_ATTRIBUTES,
                (string) __('The additional attributes of this row cannot be read, so your permissions cannot be checked.')
            );

            return false;
        }

        $replace = $subject->getBehavior() === Import::BEHAVIOR_REPLACE;
        $submitted = $this->submittedValues($written, $protected, $replace);
        $stored = isset($this->replacing[$subject])
            ? $this->valuesBeforeReplace($subject, $sku, $protected)
            : ($submitted === [] ? null : $this->storedValues($sku, array_keys($submitted)));
        $changed = $this->changedAttributes($submitted, $stored);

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
     * The row with additional_attributes taken apart by core itself. How it is split depends on the separator
     * and enclosure chosen for the import, so a reading of our own could judge other values than core writes.
     *
     * @param array<string, mixed> $rowData
     * @return array<string, mixed>|null null when core cannot read it
     */
    private function readAsCore(ImportProduct $subject, array $rowData): ?array
    {
        if (empty($rowData[self::ADDITIONAL_ATTRIBUTES])) {
            return $rowData;
        }

        try {
            return (new \ReflectionMethod(ImportProduct::class, '_parseAdditionalAttributes'))->invoke($subject, $rowData);
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * Replace deletes and recreates the product, so there a blank or absent column is a real value
     * (empty) and is kept. Otherwise blank means not submitted and is dropped.
     *
     * @param array<string, mixed> $rowData
     * @param array<int, string> $protected
     * @return array<string, string>
     */
    private function submittedValues(array $rowData, array $protected, bool $replace): array
    {
        $effective = [];
        foreach ($protected as $code) {
            $value = $rowData[$code] ?? '';
            $value = is_scalar($value) ? trim((string) $value) : (string) json_encode($value);
            if ($replace || $value !== '') {
                $effective[$code] = $value;
            }
        }

        return $effective;
    }

    /**
     * @param array<string, string> $submitted
     * @param array<string, mixed>|null $stored null when the product does not exist yet
     * @return array<int, string> attribute codes whose stored value differs, in submitted order
     */
    private function changedAttributes(array $submitted, ?array $stored): array
    {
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
     * Read at a product's first row, for every protected attribute, as a later row may carry other columns.
     *
     * @param array<int, string> $protected
     * @return array<string, mixed>|null null when the product did not exist
     */
    private function valuesBeforeReplace(ImportProduct $subject, string $sku, array $protected): ?array
    {
        $key = mb_strtolower($sku);

        if (!array_key_exists($key, $this->replacing[$subject])) {
            $this->replacing[$subject][$key] = $this->storedValues($sku, $protected);
        }

        return $this->replacing[$subject][$key];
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

        $stock = array_intersect($codes, StockValues::CODES);
        $eav = array_values(array_diff($codes, $stock));
        $values = [];

        if ($eav !== []) {
            // With the SKU, because core answers a single stored value without its attribute code.
            $raw = $this->productResource->getAttributeRawValue((int) $id, ['sku', ...$eav], 0);
            $values = is_array($raw) ? $raw : [];
        }

        if ($stock !== []) {
            $values += StockValues::of($this->stockRegistry->getStockItemBySku($sku));
        }

        return $values;
    }
}
