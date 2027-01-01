<?php

declare(strict_types=1);

namespace Acme\Rows\Ui;

use Magento\Catalog\Model\Locator\LocatorInterface;
use Magento\Ui\DataProvider\Modifier\ModifierInterface;

/** Adds a tab with dynamic rows, which Nebula can only name. */
class Modifier implements ModifierInterface
{
    public function __construct(private readonly LocatorInterface $locator)
    {
    }

    public function modifyData(array $data)
    {
        $data[$this->locator->getProduct()->getId()]['product']['acme_rows'] = [
            'heading' => 'Keep',
            'rows' => [['qty' => '1'], ['qty' => '5']],
        ];

        return $data;
    }

    public function modifyMeta(array $meta)
    {
        $qty = ['componentType' => 'field', 'dataType' => 'text', 'formElement' => 'input', 'label' => __('Qty')];
        $record = [
            'componentType' => 'container',
            'component' => 'Magento_Ui/js/dynamic-rows/record',
            'isTemplate' => true,
            'is_collection' => true,
            'dataScope' => '',
        ];
        $meta['acme_rows'] = [
            'arguments' => ['data' => ['config' => [
                'componentType' => 'fieldset',
                'label' => __('Acme Price Rows'),
                'dataScope' => 'data.product.acme_rows',
            ]]],
            'children' => [
                'heading' => ['arguments' => ['data' => ['config' => ['label' => __('Rows heading')] + $qty]]],
                'rows' => [
                    'arguments' => ['data' => ['config' => [
                        'componentType' => 'dynamicRows',
                        'component' => 'Magento_Ui/js/dynamic-rows/dynamic-rows',
                        'template' => 'ui/dynamic-rows/templates/default',
                        'recordTemplate' => 'record',
                        'dataScope' => '',
                    ]]],
                    'children' => ['record' => [
                        'arguments' => ['data' => ['config' => $record]],
                        'children' => ['qty' => ['arguments' => ['data' => ['config' => $qty]]]],
                    ]],
                ],
            ],
        ];

        return $meta;
    }
}
