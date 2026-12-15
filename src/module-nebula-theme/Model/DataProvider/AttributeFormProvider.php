<?php

declare(strict_types=1);

namespace Nebula\Theme\Model\DataProvider;

use Magento\Catalog\Model\Product\Attribute\Frontend\Inputtype\Presentation;
use Magento\Catalog\Model\ResourceModel\Eav\AttributeFactory;
use Magento\Framework\Module\Manager as ModuleManager;
use Magento\Framework\Stdlib\DateTime\TimezoneInterface;
use Nebula\Component\Api\V1\FormDataProviderInterface;

class AttributeFormProvider implements FormDataProviderInterface
{
    public function __construct(
        private readonly AttributeFactory $attributeFactory,
        private readonly Presentation $presentation,
        private readonly TimezoneInterface $timezone,
        private readonly ModuleManager $moduleManager
    ) {
    }

    public function getData(array $config, array $params = []): array
    {
        $entityId = $params['entityId'] ?? null;
        if ($entityId === null) {
            return [];
        }

        /** @var \Magento\Catalog\Model\ResourceModel\Eav\Attribute $attribute */
        $attribute = $this->attributeFactory->create();
        $attribute->load((int) $entityId);

        if (!$attribute->getId()) {
            return [];
        }

        $data = $attribute->getData();
        $data['store_labels'] = $attribute->getStoreLabels();
        // Swatches' save plugin maps the swatch post names back to `option`; with it off, edit as a dropdown.
        $additional = $this->moduleManager->isEnabled('Magento_Swatches')
            ? $this->additionalData((string) ($data['additional_data'] ?? ''))
            : [];
        $data['frontend_input'] = $this->presentationInputType(
            (string) $this->presentation->getPresentationInputType($attribute),
            $additional
        );
        foreach (['update_product_preview_image', 'use_product_image_for_swatch'] as $key) {
            if (isset($additional[$key])) {
                $data[$key] = (string) (int) $additional[$key];
            }
        }

        /*
         * Labels are posted as `frontend_label[<storeId>]`, element 0 being the admin
         * default, because that is the shape Magento's save controller reads. The
         * attribute itself carries the default as a plain string, so state it in the
         * indexed shape the field names describe.
         *
         * Without this, the form's `frontend_label[0]` field resolved to nothing:
         * `Form::getFieldValue()` walks the bracket path onto a scalar and gives up.
         * The Default Label rendered empty, and it is `required` — so this was not a
         * cosmetic gap. `validate()` returned false on it and the whole form failed
         * validation, which means no product attribute could be saved from this screen
         * at all. Measured 2026-09-02 on an attribute whose label was plainly visible
         * one panel to the right.
         */
        $data['frontend_label'] = [0 => (string) ($data['frontend_label'] ?? '')]
            + array_map('strval', $attribute->getStoreLabels());

        $defaultField = $attribute->getDefaultValueByInput($attribute->getFrontendInput());
        if ($defaultField) {
            $data[$defaultField] = $this->defaultValue($defaultField, $attribute->getDefaultValue());
        }

        if (in_array($attribute->getFrontendInput(), ['select', 'multiselect'])) {
            $options = [];
            if ($attribute->getSource()) {
                foreach ($attribute->getSource()->getAllOptions(false) as $option) {
                    $options[] = [
                        'value' => $option['value'],
                        'label' => $option['label'],
                    ];
                }
            }
            $data['_options'] = $options;
        }

        return $data;
    }

    /**
     * The stored default as its type's field shows it.
     *
     * Core's Save reads `default_value` from one param per input type (`default_value_text`, `_yesno`, ...)
     * and writes it even when that param is absent, so each field has to open on the stored default or a
     * save wipes it. A datetime default is stored in UTC and parsed back in the store timezone.
     *
     * @param string $field
     * @param mixed $value
     * @return string
     */
    private function defaultValue(string $field, mixed $value): string
    {
        $value = (string) ($value ?? '');
        if ($field !== 'default_value_datetime' || $value === '') {
            return $value;
        }

        try {
            return (new \DateTimeImmutable($value, new \DateTimeZone('UTC')))
                ->setTimezone(new \DateTimeZone($this->timezone->getConfigTimezone()))
                ->format('Y-m-d H:i:s');
        } catch (\Exception) {
            return '';
        }
    }

    /**
     * A swatch attribute is stored as `select` with its swatch type in `additional_data`; the form shows it as
     * the type core's form offers (Swatches `Block\Adminhtml\Product\Attribute\Edit\Form::addValues()`).
     *
     * @param array<string, mixed> $additional
     */
    private function presentationInputType(string $inputType, array $additional): string
    {
        $swatchType = $additional['swatch_input_type'] ?? null;

        return $inputType === 'select' && in_array($swatchType, ['visual', 'text'], true)
            ? 'swatch_' . $swatchType
            : $inputType;
    }

    /**
     * @return array<string, mixed>
     */
    private function additionalData(string $serialized): array
    {
        $decoded = $serialized !== '' ? json_decode($serialized, true) : null;

        return is_array($decoded) ? $decoded : [];
    }
}
