<?php

declare(strict_types=1);

namespace Nebula\Theme\ViewModel;

use Magento\Customer\Model\AttributeMetadataDataProvider;
use Magento\Framework\View\Element\Block\ArgumentInterface;

/**
 * The field list for the edit-order-address page, read from customer address
 * metadata rather than written down.
 *
 * Which fields that page shows is a store's decision, not ours. The set comes
 * from the attributes assigned to the `adminhtml_customer_address` form, in the
 * order and with the required flags recorded there, which is the same source
 * `Order\AddressSave` itself consults and the same one core's form block builds
 * from. Hard-coding "firstname, lastname, street…" would be right on a default
 * install and wrong on any install that added an attribute, hid the middle
 * name, or made the company mandatory.
 *
 * Country and region stay out of the generic list and are rendered by hand,
 * because they are a live pair: a country with regions gets a select, one
 * without gets a free-text box, and the swap happens in the browser.
 */
class OrderAddressFields implements ArgumentInterface
{
    /** @var string EAV entity the order address borrows its shape from. */
    private const ENTITY_TYPE = 'customer_address';

    /** @var string The admin form whose attribute assignment defines the field list. */
    private const FORM_CODE = 'adminhtml_customer_address';

    /**
     * Attributes the template renders itself, keyed to the marker it gets.
     * `street` is multiline and posts as `street[N]`; `country_id` and `region`
     * are the live pair. `region_id` shares the region row, so it is dropped
     * rather than given a marker of its own — it also carries
     * `frontend_input = hidden`, which the generic branch could not render.
     *
     * @var array<string, string>
     */
    private const SPECIAL = [
        'street' => 'street',
        'country_id' => 'country',
        'region' => 'region',
    ];

    public function __construct(
        private readonly AttributeMetadataDataProvider $attributeMetadata,
        private readonly CountryRegionOptions $countryRegionOptions
    ) {
    }

    /**
     * Every field the form shows, in the order the attribute assignment gives
     * them, each tagged with how the template should render it.
     *
     * @return list<array{kind: string, code: string, label: string, required: bool, options: list<array{value: string, label: string}>}>
     */
    public function getFields(): array
    {
        $fields = [];

        foreach ($this->attributes() as $attribute) {
            $code = (string) $attribute->getAttributeCode();

            if ($code === 'region_id') {
                continue;
            }

            $fields[] = [
                'kind' => self::SPECIAL[$code] ?? 'plain',
                'code' => $code,
                'label' => (string) ($attribute->getStoreLabel() ?: $attribute->getFrontendLabel() ?: $code),
                'required' => (bool) $attribute->getIsRequired(),
                'options' => $this->options($attribute),
            ];
        }

        return $fields;
    }

    /**
     * How many street lines this store is configured for. The attribute knows;
     * core reads the same number to build its inputs.
     */
    public function getStreetLineCount(): int
    {
        $street = $this->attribute('street');
        $lines = $street ? (int) $street->getMultilineCount() : 0;

        return $lines > 0 ? $lines : 1;
    }

    /**
     * @return array<int, array{value: string, label: string}>
     */
    public function getCountryOptions(): array
    {
        return $this->countryRegionOptions->getCountryOptions();
    }

    /**
     * Country code => region id => name, for the client-side cascade.
     *
     * @return array<string, array<string, string>>
     */
    public function getRegionMap(): array
    {
        return $this->countryRegionOptions->getRegionMap();
    }

    /**
     * @return \Magento\Eav\Model\Entity\Attribute\AbstractAttribute[]
     */
    private function attributes(): array
    {
        $collection = $this->attributeMetadata->loadAttributesCollection(self::ENTITY_TYPE, self::FORM_CODE);
        $attributes = [];

        foreach ($collection as $attribute) {
            // Deliberately stricter than core, which renders every attribute in
            // this collection. `is_visible` is what the store config writes when
            // Name Prefix / Middle Name / Suffix / Fax are switched off, so core's
            // order-address form shows four fields the store has explicitly
            // hidden everywhere else. Honouring the flag is the whole point of
            // reading metadata instead of writing the list down.
            if (!$attribute->getIsVisible()) {
                continue;
            }

            $attributes[] = $attribute;
        }

        return $attributes;
    }

    private function attribute(string $code): ?object
    {
        foreach ($this->attributes() as $attribute) {
            if ($attribute->getAttributeCode() === $code) {
                return $attribute;
            }
        }

        return null;
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    private function options(object $attribute): array
    {
        if (!in_array($attribute->getFrontendInput(), ['select', 'multiselect', 'boolean'], true)) {
            return [];
        }

        try {
            $source = $attribute->getSource();
            $raw = $source ? $source->getAllOptions() : [];
        } catch (\Throwable) {
            return [];
        }

        $options = [];

        foreach ($raw as $option) {
            if (!is_array($option) || is_array($option['value'] ?? null)) {
                continue;
            }
            $options[] = [
                'value' => (string) ($option['value'] ?? ''),
                'label' => (string) ($option['label'] ?? ''),
            ];
        }

        return $options;
    }
}
