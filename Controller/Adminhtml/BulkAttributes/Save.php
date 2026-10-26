<?php

declare(strict_types=1);

namespace Nebula\Theme\Controller\Adminhtml\BulkAttributes;

use Magento\Backend\App\Action;
use Magento\Catalog\Api\Data\ProductAttributeInterface;
use Magento\Catalog\Helper\Product\Edit\Action\Attribute as AttributeHelper;
use Magento\Catalog\Model\Product;
use Magento\Catalog\Model\Product\Filter\DateTime as DateTimeFilter;
use Magento\Catalog\Model\ProductFactory;
use Magento\Eav\Model\Config as EavConfig;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\Controller\Result\Redirect;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Stdlib\DateTime;
use Magento\Framework\Stdlib\DateTime\TimezoneInterface;
use Nebula\Form\Model\Field\FieldAclGuard;
use Nebula\Theme\Model\Product\BulkAttributeSaver;
use Nebula\Theme\Model\Product\BulkInventoryFields;
use Nebula\Theme\Model\Product\BulkInventoryUpdater;
use Nebula\Theme\Model\Product\BulkOfferedAttributes;
use Nebula\Theme\Model\Product\BulkSelectionFingerprint;

/**
 * Save endpoint for the Nebula bulk attribute form
 * (mounted on `catalog_product_action_attribute_edit`, posted to by
 * `Nebula_Theme::product/bulk-attributes.phtml`).
 *
 * Core's own Save always publishes to the message queue and reports success,
 * which on an install without running consumers is a success message over a
 * write that never happens. This controller routes through
 * {@see BulkAttributeSaver} instead: small selections apply immediately, big
 * ones queue, and the admin is told which of the two happened.
 *
 * The POST contract: `attributes[<code>]` carries every rendered field, and
 * `toggle[<code>]` says which of them the admin actually asked to change.
 * Only toggled attributes are applied — the Nebula form serializes every
 * registered field model, so "unticked fields are untouched" is enforced
 * here, not in the browser.
 */
class Save extends Action implements HttpPostActionInterface
{
    public const ADMIN_RESOURCE = 'Magento_Catalog::update_attributes';

    public function __construct(
        Action\Context $context,
        private readonly AttributeHelper $attributeHelper,
        private readonly BulkOfferedAttributes $offeredAttributes,
        private readonly BulkAttributeSaver $bulkAttributeSaver,
        private readonly EavConfig $eavConfig,
        private readonly ProductFactory $productFactory,
        private readonly DateTimeFilter $dateTimeFilter,
        private readonly TimezoneInterface $timezone,
        private readonly FieldAclGuard $fieldAclGuard,
        private readonly BulkInventoryFields $inventoryFields,
        private readonly BulkInventoryUpdater $inventoryUpdater,
        private readonly BulkSelectionFingerprint $selectionFingerprint
    ) {
        parent::__construct($context);
    }

    /**
     * @param string $name
     * @return array<string, mixed>
     */
    private function arrayParam(string $name): array
    {
        $value = $this->getRequest()->getParam($name, []);

        return is_array($value) ? $value : [];
    }

    public function execute(): Redirect
    {
        $productIds = $this->attributeHelper->getProductIds();
        if (!is_array($productIds) || $productIds === []) {
            $this->messageManager->addErrorMessage(__('Please select products for attributes update.'));

            return $this->resultRedirectFactory->create()->setPath('catalog/product/', ['_current' => true]);
        }

        $productIds = array_map('intval', $productIds);
        $storeId = $this->attributeHelper->getSelectedStoreId();
        $count = count($productIds);

        $postedSelection = $this->getRequest()->getParam(BulkSelectionFingerprint::PARAM);
        if (!$this->selectionFingerprint->matches($productIds, $postedSelection)) {
            $this->messageManager->addErrorMessage(__(
                'Nothing was changed: the product selection changed after this page was opened,'
                . ' for example by Update Attributes in another tab. Check the selection below and save again.'
            ));

            return $this->redirectBackToForm($storeId);
        }

        try {
            $attributesData = $this->collectToggledAttributes();
            // ConfigurableProduct's TypeTransitionManager plugin reads a non-empty `attributes` param as the
            // configurable matrix, and the has-weight transition of a synchronous save runs inside this request.
            $this->getRequest()->setParam('attributes', []);
            $addWebsiteIds = $this->websiteIds('add_website_ids');
            $removeWebsiteIds = $this->websiteIds('remove_website_ids');
            $inventoryData = $this->inventoryFields->collect(
                $this->arrayParam('inventory'),
                $this->arrayParam('toggle_inventory')
            );
            $changesWebsites = $addWebsiteIds !== [] || $removeWebsiteIds !== [];
            $hasAttributePart = $attributesData !== [] || $changesWebsites;

            if (!$hasAttributePart && $inventoryData === []) {
                $this->messageManager->addNoticeMessage(
                    __('Nothing was changed: no attribute or inventory field was ticked and no website assignment was selected.')
                );

                return $this->redirectBackToForm($storeId);
            }

            $this->validateAttributes($attributesData);
            $this->inventoryUpdater->validate($productIds, $inventoryData);

            $websiteId = (int) $this->attributeHelper->getStoreWebsiteId($storeId);
            $attributesPath = $hasAttributePart
                ? $this->bulkAttributeSaver->save(
                    $productIds,
                    $attributesData,
                    $addWebsiteIds,
                    $removeWebsiteIds,
                    $storeId,
                    $websiteId
                )
                : null;
        } catch (LocalizedException $e) {
            $this->messageManager->addErrorMessage($e->getMessage());

            return $this->redirectBackToForm($storeId);
        } catch (\Exception $e) {
            $this->messageManager->addExceptionMessage(
                $e,
                (string) __('Something went wrong while updating the product(s) attributes.')
            );

            return $this->redirectBackToForm($storeId);
        }

        // From here the attribute part is written or queued, so the selection is cleared whatever the inventory
        // part does: a retry from the kept selection would apply the attributes, or queue them, a second time.
        $this->attributeHelper->setProductIds([]);
        $inventoryPath = null;
        if ($inventoryData !== []) {
            try {
                $inventoryPath = $this->inventoryUpdater->apply(
                    $productIds,
                    $inventoryData,
                    $websiteId,
                    $this->bulkAttributeSaver->pathFor($count) === BulkAttributeSaver::PATH_SYNC
                ) ? BulkAttributeSaver::PATH_SYNC : BulkAttributeSaver::PATH_QUEUE;
            } catch (\Exception $e) {
                $savedParts = implode('+', array_keys(array_filter([
                    'attributes' => $attributesData !== [],
                    'websites' => $changesWebsites,
                ])));
                $this->messageManager->addExceptionMessage($e, (string) match ($savedParts) {
                    '' => __('The Advanced Inventory update failed: %1', $e->getMessage()),
                    'attributes' => __(
                        'The attributes were saved, but the Advanced Inventory update failed: %1',
                        $e->getMessage()
                    ),
                    'websites' => __(
                        'The website assignment was saved, but the Advanced Inventory update failed: %1',
                        $e->getMessage()
                    ),
                    default => __(
                        'The attributes and the website assignment were saved,'
                        . ' but the Advanced Inventory update failed: %1',
                        $e->getMessage()
                    ),
                });
            }
        }

        $this->reportOutcome($count, $attributesPath, $inventoryPath, $attributesData !== [], $changesWebsites);

        return $this->resultRedirectFactory->create()->setPath('catalog/product/', ['store' => $storeId]);
    }

    /**
     * One message per outcome. Both parts take the same path for a given selection size, so a mixed outcome
     * only arises when the inventory part failed after the attribute part was written or queued.
     *
     * @param int $count
     * @param string|null $attributesPath null when the save had no attribute part
     * @param string|null $inventoryPath null when the save had no inventory part, or it failed
     * @param bool $changesAttributes whether the attribute part wrote attribute values
     * @param bool $changesWebsites whether the attribute part added or removed website ids
     * @return void
     */
    private function reportOutcome(
        int $count,
        ?string $attributesPath,
        ?string $inventoryPath,
        bool $changesAttributes,
        bool $changesWebsites
    ): void {
        $paths = array_filter([$attributesPath, $inventoryPath]);
        if ($paths === []) {
            return;
        }
        if (!in_array(BulkAttributeSaver::PATH_QUEUE, $paths, true)) {
            $parts = implode('+', array_keys(array_filter([
                'attributes' => $attributesPath !== null && $changesAttributes,
                'websites' => $attributesPath !== null && $changesWebsites,
                'inventory' => $inventoryPath !== null,
            ])));
            $this->messageManager->addSuccessMessage(match ($parts) {
                'attributes' => __('The attributes of %1 products have been updated.', $count),
                'websites' => __('The website assignment of %1 products has been updated.', $count),
                'inventory' => __('The Advanced Inventory of %1 products has been updated.', $count),
                'attributes+websites' => __(
                    'The attributes and the website assignment of %1 products have been updated.',
                    $count
                ),
                'attributes+inventory' => __(
                    'The attributes and the Advanced Inventory of %1 products have been updated.',
                    $count
                ),
                'websites+inventory' => __(
                    'The website assignment and the Advanced Inventory of %1 products have been updated.',
                    $count
                ),
                default => __(
                    'The attributes, the website assignment and the Advanced Inventory of %1 products have been updated.',
                    $count
                ),
            });

            return;
        }
        $this->messageManager->addNoticeMessage(__(
            'The update for %1 products was queued for background processing.'
            . ' It is applied when the message queue consumers run; until they do, nothing changes.',
            $count
        ));
    }

    /**
     * The selection is still in the session, so the form page can be rendered
     * again for a retry; losing it would bounce the admin to the grid with the
     * error out of sight of the form it belongs to.
     */
    private function redirectBackToForm(int $storeId): Redirect
    {
        return $this->resultRedirectFactory->create()
            ->setPath('catalog/product_action_attribute/edit', ['store' => $storeId]);
    }

    /**
     * Toggled attributes only, restricted to the SAME offered list the form
     * renders ({@see BulkOfferedAttributes}) and sanitized the way core's Save
     * sanitizes. Reading the shared list rather than the raw helper collection
     * is what stops a crafted POST from writing an attribute the form never
     * offered (a held-out media path, or an invisible system attribute).
     *
     * @return array<string, mixed>
     * @throws LocalizedException
     */
    private function collectToggledAttributes(): array
    {
        $posted = $this->getRequest()->getParam('attributes', []);
        $toggles = $this->getRequest()->getParam('toggle', []);
        if (!is_array($posted)) {
            $posted = [];
        }
        if (!is_array($toggles)) {
            return [];
        }

        $offered = $this->offeredAttributes->all();

        $attributesData = [];
        foreach ($toggles as $attributeCode => $ticked) {
            $attributeCode = (string) $attributeCode;
            if (!$ticked || !isset($offered[$attributeCode])) {
                continue;
            }

            if (!$this->fieldAclGuard->isEditable($attributeCode)) {
                throw new LocalizedException(
                    __('You do not have permission to change the "%1" attribute.', $attributeCode)
                );
            }

            $isMultiselect = $offered[$attributeCode]->getFrontendInput() === 'multiselect';

            // A multiselect cleared to empty emits no input, so the ticked
            // code is absent from the POST. That is a deliberate "set to
            // none", not a no-op: treat it as an empty value rather than
            // dropping it, or the save would report success while leaving the
            // attribute untouched.
            if (!array_key_exists($attributeCode, $posted)) {
                if (!$isMultiselect) {
                    continue;
                }
                $attributesData[$attributeCode] = '';
                continue;
            }

            $attributesData[$attributeCode] = $this->sanitizeValue(
                $attributeCode,
                $posted[$attributeCode],
                $isMultiselect
            );
        }

        return $attributesData + $this->collectHasWeight($toggles, $posted, $offered);
    }

    /**
     * Core's "Does this have a weight?" switch beside Weight. It is not an EAV attribute, so it is applied
     * with the Weight row's toggle; core's Product\Action::updateAttributes() then turns the selected
     * simple and virtual products into each other and leaves every other type alone.
     *
     * @param array<string, mixed> $toggles
     * @param array<string, mixed> $posted
     * @param array<string, mixed> $offered
     * @return array<string, string>
     * @throws LocalizedException
     */
    private function collectHasWeight(array $toggles, array $posted, array $offered): array
    {
        $code = ProductAttributeInterface::CODE_HAS_WEIGHT;
        if (empty($toggles['weight']) || !isset($offered['weight']) || !array_key_exists($code, $posted)) {
            return [];
        }

        $value = $posted[$code];
        if ($value !== '0' && $value !== '1') {
            throw new LocalizedException(__('Choose whether the products have a weight.'));
        }

        return [$code => $value];
    }

    /**
     * Mirrors the type coercion in core's Save::sanitizeProductAttributes():
     * datetime backends go through the locale date filter (and to UTC for
     * datetime frontends), multiselect arrays collapse to the stored CSV shape.
     *
     * @throws LocalizedException
     */
    private function sanitizeValue(string $attributeCode, mixed $value, bool $isMultiselect): mixed
    {
        $attribute = $this->eavConfig->getAttribute(Product::ENTITY, $attributeCode);

        if ($attribute->getBackendType() === 'datetime') {
            $date = !empty($value) ? $this->dateTimeFilter->filter((string) $value) : null;
            if ($date && $attribute->getFrontendInput() === 'datetime') {
                $date = $this->timezone->convertConfigTimeToUtc($date, DateTime::DATETIME_PHP_FORMAT);
            }

            return $date;
        }

        if ($isMultiselect && is_array($value)) {
            return implode(',', $value);
        }

        return $value;
    }

    /**
     * Backend validation against a throwaway product carrying only the posted
     * values — the same shape core's Save validates, including the special
     * price date-range coupling.
     *
     * @param array<string, mixed> $attributesData
     * @throws LocalizedException
     */
    private function validateAttributes(array $attributesData): void
    {
        if ($attributesData === []) {
            return;
        }

        $product = $this->productFactory->create();
        $product->setData($attributesData);

        if (
            array_key_exists('special_from_date', $attributesData)
            || array_key_exists('special_to_date', $attributesData)
        ) {
            $this->eavConfig->getAttribute(Product::ENTITY, 'special_from_date')
                ->setMaxValue($product->getSpecialToDate());
        }

        try {
            foreach (array_keys($attributesData) as $attributeCode) {
                if ($attributeCode === ProductAttributeInterface::CODE_HAS_WEIGHT) {
                    continue;
                }
                $this->eavConfig->getAttribute(Product::ENTITY, $attributeCode)
                    ->getBackend()
                    ->validate($product);
            }
        } catch (\Magento\Eav\Model\Entity\Attribute\Exception $e) {
            throw new LocalizedException(__($e->getMessage()));
        }
    }

    /**
     * @return int[]
     */
    private function websiteIds(string $param): array
    {
        $ids = $this->getRequest()->getParam($param, []);
        if (!is_array($ids)) {
            return [];
        }

        return array_values(array_filter(array_map('intval', $ids)));
    }
}
