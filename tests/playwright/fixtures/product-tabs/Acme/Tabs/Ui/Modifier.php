<?php

declare(strict_types=1);

namespace Acme\Tabs\Ui;

use Magento\Catalog\Model\Locator\LocatorInterface;
use Magento\Framework\FlagManager;
use Magento\Ui\DataProvider\Modifier\ModifierInterface;

/** Adds a tab of plain fields and one field that needs its own script. */
class Modifier implements ModifierInterface
{
    public function __construct(
        private readonly LocatorInterface $locator,
        private readonly FlagManager $flags
    ) {
    }

    public function modifyData(array $data)
    {
        $id = $this->locator->getProduct()->getId();
        $stored = $id ? (array) $this->flags->getFlagData('acme_tabs_' . $id) : [];
        if (!empty($stored['notes'])) {
            $data[$id]['acme_notes'] = $stored['notes'];
        }
        if (!empty($stored['shipping'])) {
            $data[$id]['product']['acme'] = $stored['shipping'];
        }

        return $data;
    }

    public function modifyMeta(array $meta)
    {
        $meta['acme_shipping'] = [
            'arguments' => ['data' => ['config' => [
                'componentType' => 'fieldset',
                'label' => __('Acme Shipping'),
                'collapsible' => true,
                'dataScope' => 'data.product.acme',
                'sortOrder' => 90,
            ]]],
            'children' => [
                'title' => $this->field('Parcel title', 'input', ['validation' => ['required-entry' => true]]),
                'memo' => $this->field('Parcel memo', 'textarea'),
                'size' => $this->field('Parcel size', 'select', ['options' => [
                    ['value' => 's', 'label' => __('Small')],
                    ['value' => 'l', 'label' => __('Large')],
                ]]),
                'days' => $this->field('Pickup days', 'multiselect', ['options' => [
                    ['value' => 'mo', 'label' => __('Monday')],
                    ['value' => 'tu', 'label' => __('Tuesday')],
                ]]),
                'fragile' => $this->field('Fragile', 'checkbox', ['valueMap' => ['true' => '1', 'false' => '0']]),
                'until' => $this->field('Valid until', 'date'),
                'secret' => $this->field('Hidden code', 'input', ['visible' => false, 'default' => 'H-1']),
                'map' => $this->field('Drop off map', 'input', [
                    'component' => 'Acme_Tabs/js/map',
                    'default' => '51.1,4.2',
                ]),
            ],
        ];

        return $meta;
    }

    private function field(string $label, string $element, array $config = []): array
    {
        return ['arguments' => ['data' => ['config' => $config + [
            'componentType' => 'field',
            'dataType' => 'text',
            'formElement' => $element,
            'label' => __($label),
        ]]]];
    }
}
