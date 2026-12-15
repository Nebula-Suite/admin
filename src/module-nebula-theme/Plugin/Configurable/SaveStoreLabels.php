<?php

declare(strict_types=1);

namespace Nebula\Theme\Plugin\Configurable;

use Magento\Catalog\Api\Data\ProductInterface;
use Magento\ConfigurableProduct\Model\Product\SaveHandler;
use Magento\Framework\App\RequestInterface;
use Nebula\Theme\Model\Product\SuperAttributeStoreLabels;

/**
 * Writes the store view's own attribute labels after core has saved the configurable's options.
 *
 * On a store view the variations editor posts the default label as `label`, so core sees no change
 * and keeps the option, and the store view's label as `store_label` beside `use_default`. Only a
 * request that carries the editor's marker is acted on.
 */
class SaveStoreLabels
{
    private const SECTION_MARKER = 'configurable';

    public function __construct(
        private readonly RequestInterface $request,
        private readonly SuperAttributeStoreLabels $labels
    ) {
    }

    /**
     * @param SaveHandler $subject
     * @param ProductInterface $result
     * @return ProductInterface
     */
    public function afterExecute(SaveHandler $subject, $result)
    {
        $storeId = (int) $this->request->getParam('store', 0);
        $sections = $this->request->getParam('nebula_sections');
        $marked = is_array($sections) && in_array(self::SECTION_MARKER, $sections, true);
        $edited = $result instanceof ProductInterface && (int) $result->getId() === (int) $this->request->getParam('id');
        if ($storeId === 0 || !$marked || !$edited) {
            return $result;
        }

        $product = (array) $this->request->getParam('product', []);
        foreach ((array) ($product['configurable_attributes_data'] ?? []) as $attributeId => $data) {
            if (!is_array($data) || !array_key_exists('use_default', $data)) {
                continue;
            }
            $label = trim((string) ($data['store_label'] ?? ''));
            $this->labels->save(
                $result,
                (int) $attributeId,
                $storeId,
                (bool) $data['use_default'] || $label === '' ? null : $label
            );
        }

        return $result;
    }
}
