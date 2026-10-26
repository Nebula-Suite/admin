<?php

declare(strict_types=1);

namespace Nebula\Form\Model\Eav;

use Nebula\Form\Block\EavForm;
use Nebula\Form\Model\Field\EavFieldResolver;

/**
 * Computes the list of attribute groups (and their attributes) that were NOT
 * explicitly laid out in the form JSON and are therefore eligible for
 * auto-rendering at the tail of the form.
 *
 * Extracted from {@see EavForm::getRemainingAttributeGroups()}.
 */
class AttributeGroupRenderer
{
    /** @var array<int, string> */
    private const SKIP_FRONTEND_INPUTS = ['gallery', 'media_image'];

    /** @var array<int, string> */
    private const SKIP_ATTRIBUTE_CODES = ['category_ids', 'quantity_and_stock_status'];

    /** @var array<string, string> Entity type code => the form code an attribute lists in `used_in_forms`. */
    private const ADMIN_FORM_CODES = [
        'customer' => 'adminhtml_customer',
        'customer_address' => 'adminhtml_customer_address',
    ];

    public function __construct(
        private readonly AttributeGroupLoader $groupLoader,
        private readonly EavFieldResolver $fieldResolver
    ) {
    }

    /**
     * @param array<string, mixed>      $definition   Full form definition.
     * @param array<string, mixed>      $entityData   Current entity data (for applicability checks).
     * @param array<int, string>        $explicitCodes  Attribute codes already rendered by the layout.
     * @param array<int, string>        $explicitGroups Group codes explicitly rendered.
     *
     * @return array<string, array{label: string, attributes: \Magento\Eav\Model\Entity\Attribute\AbstractAttribute[]}>
     */
    public function getRemainingGroups(
        string $entityTypeCode,
        array $definition,
        array $entityData,
        array $explicitCodes,
        array $explicitGroups
    ): array {
        $excludeGroups = $definition['excludeGroups'] ?? [];
        $attributeSetId = isset($entityData['attribute_set_id'])
            ? (int) $entityData['attribute_set_id']
            : null;
        $result = [];

        foreach ($this->groupLoader->getAttributeGroups($entityTypeCode, $attributeSetId) as $group) {
            $groupCode = $group->getAttributeGroupCode();

            if (in_array($groupCode, $explicitGroups, true)) {
                continue;
            }

            if (in_array($groupCode, $excludeGroups, true)) {
                continue;
            }

            $filtered = $this->filterAttributes(
                $this->groupLoader->getGroupAttributes($entityTypeCode, $groupCode, $attributeSetId),
                $explicitCodes,
                $entityData
            );

            if ($filtered !== []) {
                $result[$groupCode] = [
                    'label' => $group->getAttributeGroupName(),
                    'attributes' => $filtered,
                ];
            }
        }

        return $result;
    }

    /**
     * @param \Magento\Eav\Model\Entity\Attribute\AbstractAttribute[] $attributes
     * @param array<int, string> $explicitCodes
     * @param array<string, mixed> $entityData
     * @return \Magento\Eav\Model\Entity\Attribute\AbstractAttribute[]
     */
    private function filterAttributes(array $attributes, array $explicitCodes, array $entityData): array
    {
        $filtered = [];

        foreach ($attributes as $attribute) {
            $code = $attribute->getAttributeCode();

            if (in_array($code, $explicitCodes, true)) {
                continue;
            }
            if (in_array($code, self::SKIP_ATTRIBUTE_CODES, true)) {
                continue;
            }
            if (in_array($attribute->getFrontendInput(), self::SKIP_FRONTEND_INPUTS, true)) {
                continue;
            }
            if (!$attribute->getFrontendInput()) {
                continue;
            }
            if (method_exists($attribute, 'getIsVisible') && !$attribute->getIsVisible()) {
                continue;
            }
            if (!$this->fieldResolver->isApplicable($attribute, $entityData)) {
                continue;
            }

            $filtered[] = $attribute;
        }

        return $filtered;
    }

    /**
     * Admin-hidden attributes the form is meant to show. A third-party module that owns a value
     * (an ERP sync) sets `is_visible=0` yet lists the attribute in the admin form, and core's own
     * customer screen shows it read-only. The group renderer drops them, so they get their own section.
     *
     * @param array<string, mixed> $definition
     * @param array<string, mixed> $entityData
     * @param array<int, string>   $explicitCodes
     * @param array<int, string>   $explicitGroups
     *
     * @return \Magento\Eav\Model\Entity\Attribute\AbstractAttribute[]
     */
    public function getHiddenFormAttributes(
        string $entityTypeCode,
        array $definition,
        array $entityData,
        array $explicitCodes,
        array $explicitGroups
    ): array {
        $formCode = self::ADMIN_FORM_CODES[$entityTypeCode] ?? null;
        if ($formCode === null) {
            return [];
        }

        $excludeGroups = $definition['excludeGroups'] ?? [];
        $attributeSetId = isset($entityData['attribute_set_id'])
            ? (int) $entityData['attribute_set_id']
            : null;
        $result = [];

        foreach ($this->groupLoader->getAttributeGroups($entityTypeCode, $attributeSetId) as $group) {
            $groupCode = $group->getAttributeGroupCode();

            if (in_array($groupCode, $explicitGroups, true) || in_array($groupCode, $excludeGroups, true)) {
                continue;
            }

            foreach ($this->groupLoader->getGroupAttributes($entityTypeCode, $groupCode, $attributeSetId) as $listed) {
                $code = $listed->getAttributeCode();
                // The group collection carries no `customer_eav_attribute` columns, the config model does.
                $attribute = $this->groupLoader->getAttribute($entityTypeCode, $code);

                if (
                    $attribute === null
                    || in_array($code, $explicitCodes, true)
                    || !$attribute->getIsUserDefined()
                    || $attribute->getIsVisible()
                    || !$attribute->getFrontendInput()
                    || in_array($attribute->getFrontendInput(), self::SKIP_FRONTEND_INPUTS, true)
                    || !in_array($formCode, (array) $attribute->getUsedInForms(), true)
                ) {
                    continue;
                }

                $result[$code] = $attribute;
            }
        }

        return array_values($result);
    }
}
