<?php

declare(strict_types=1);

namespace Nebula\Roles\Plugin;

use Magento\CatalogImportExport\Model\Import\Product as ImportProduct;
use Magento\ImportExport\Model\Import;
use Nebula\Form\Model\Field\FieldAclGuard;
use Nebula\Roles\Model\ActingUser;
use Nebula\Roles\Model\Import\PriceColumns;
use Nebula\Roles\Model\Import\StoredProduct;
use Nebula\Roles\Model\Import\StoredProductReader;
use Nebula\Roles\Model\Import\StoreViewValues;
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
 */
class ProtectProductImport
{
    private const ERROR_CODE = 'nebulaRolesProtectedField';
    private const ADDITIONAL_ATTRIBUTES = 'additional_attributes';

    /** @var \WeakMap<ImportProduct, array<string, StoredProduct|null>> stored products by SKU, per running Replace */
    private \WeakMap $replacing;

    public function __construct(
        private readonly FieldAclGuard $guard,
        private readonly ActingUser $actingUser,
        private readonly StoredProductReader $reader,
        private readonly StoreViewValues $storeViews,
        private readonly PriceColumns $priceColumns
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

        $sku = trim((string) ($rowData['sku'] ?? ''));
        $protected = $sku === '' || $this->actingUser->getUserId() === null
            ? []
            : $this->guard->getUneditableAttributes();

        if ($protected === []) {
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

        $message = $this->findProblem($subject, $written, $sku, $protected);

        if ($message === null) {
            return true;
        }

        $subject->addRowError(self::ERROR_CODE, (int) $rowNum, $message[0], $message[1]);

        return false;
    }

    /**
     * The row with its additional attributes merged in by core itself.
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
     * @param array<string, mixed> $rowData
     * @param array<int, string> $protected
     * @return array{0: string, 1: string}|null column and message
     */
    private function findProblem(ImportProduct $subject, array $rowData, string $sku, array $protected): ?array
    {
        $blankIsValue = $subject->getBehavior() === Import::BEHAVIOR_REPLACE && empty($rowData['store_view_code']);
        $isReplace = isset($this->replacing[$subject]) || $subject->getBehavior() === Import::BEHAVIOR_REPLACE;
        $priceIsProtected = in_array('price', $protected, true);
        $stored = isset($this->replacing[$subject])
            ? $this->storedBeforeReplace($subject, $sku, $protected, $priceIsProtected)
            : $this->reader->read($sku, $protected, $isReplace && $priceIsProtected);

        $changed = $this->changedAttributes($rowData, $protected, $stored, $blankIsValue);

        if ($changed === [] && $priceIsProtected && ($isReplace || $subject->getBehavior() !== Import::BEHAVIOR_DELETE)) {
            $changed = array_filter([$this->priceColumns->findChanged($subject, $rowData, $stored, $isReplace)]);
        }

        if ($changed !== []) {
            return [
                $changed[0],
                (string) __('Not enough permissions to change the product field "%1".', implode(', ', $changed)),
            ];
        }

        return $isReplace && $stored !== null && $this->losesValues($stored)
            ? ['sku', (string) __('Replace removes prices from this product that your role may not change. Use Add/Update.')]
            : null;
    }

    /**
     * @param array<string, mixed> $rowData
     * @param array<int, string> $protected
     * @param StoredProduct|null $stored null when the product does not exist yet
     * @param bool $blankIsValue whether a blank or absent column empties the value
     * @return array<int, string> attribute codes whose stored value differs
     */
    private function changedAttributes(
        array $rowData,
        array $protected,
        ?StoredProduct $stored,
        bool $blankIsValue
    ): array {
        $changed = [];

        foreach ($protected as $code) {
            $submitted = $this->submittedValues($rowData, $code);

            if ($submitted === [] && $blankIsValue && $stored !== null) {
                $submitted = [''];
            }

            foreach ($submitted as $value) {
                if ($stored === null || $this->differs($value, $code, $stored, (string) ($rowData['store_view_code'] ?? ''))) {
                    $changed[] = $code;
                    break;
                }
            }
        }

        return $changed;
    }

    /**
     * Core knows some attributes under a second column name. Both have to be unchanged.
     *
     * @param array<string, mixed> $rowData
     * @return array<int, string> the values that are not blank
     */
    private function submittedValues(array $rowData, string $code): array
    {
        /** @var array<string, string> $fileNames */
        $fileNames = (new \ReflectionProperty(ImportProduct::class, '_fieldsMap'))->getDefaultValue();
        $values = [];

        foreach (array_unique([$code, $fileNames[$code] ?? $code]) as $column) {
            $value = $rowData[$column] ?? '';
            $values[] = is_scalar($value) ? trim((string) $value) : (string) json_encode($value);
        }

        return array_values(array_filter($values, static fn (string $value): bool => $value !== ''));
    }

    private function differs(string $value, string $code, StoredProduct $stored, string $storeCode): bool
    {
        foreach ($this->storeViews->writtenBy($storeCode, $code) as $storeId) {
            if (!ValueComparator::same($value, $stored->valueAt($code, $storeId))) {
                return true;
            }
        }

        return false;
    }

    /**
     * A row cannot tell whether a later one puts these back, so Replace is refused when the product has any.
     */
    private function losesValues(StoredProduct $stored): bool
    {
        foreach ($stored->storeValues as $code => $values) {
            foreach ($values as $value) {
                if (!ValueComparator::same($value, $stored->values[$code] ?? null)) {
                    return true;
                }
            }
        }

        return $stored->hasPriceRows;
    }

    /**
     * Read at a product's first row, as a later row may come after the delete.
     *
     * @param array<int, string> $protected
     * @return StoredProduct|null null when the product did not exist
     */
    private function storedBeforeReplace(
        ImportProduct $subject,
        string $sku,
        array $protected,
        bool $withPriceRows
    ): ?StoredProduct {
        $products = $this->replacing[$subject];
        $key = mb_strtolower($sku);

        if (!array_key_exists($key, $products)) {
            $products[$key] = $this->reader->read($sku, $protected, $withPriceRows);
            $this->replacing[$subject] = $products;
        }

        return $products[$key];
    }
}
