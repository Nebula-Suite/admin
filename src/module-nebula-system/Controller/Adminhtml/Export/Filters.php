<?php

declare(strict_types=1);

namespace Nebula\System\Controller\Adminhtml\Export;

use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Eav\Model\Entity\Attribute;
use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\Controller\Result\JsonFactory;
use Magento\Framework\Controller\ResultInterface;
use Magento\ImportExport\Model\Export;
use Magento\ImportExport\Model\Export\EntityFiltersProviderInterface;
use Magento\ImportExport\Model\ExportFactory;

/**
 * The attribute filters for one export entity, as JSON.
 *
 * Core answers the same question with `adminhtml/export/getFilter`, which
 * renders a 445-line `Widget\Grid\Extended` and hands back its HTML. The rows
 * of that grid are not records — they are the entity's attributes, and its
 * cells are filter inputs. Nebula renders them itself, so what it needs from
 * the server is the list, not a page.
 *
 * The list comes from core's own `EntityFiltersProviderInterface` and the type
 * of each filter from `Export::getAttributeFilterType()`, so an entity that
 * teaches core a new attribute teaches this too.
 */
class Filters extends Action implements HttpGetActionInterface
{
    public const ADMIN_RESOURCE = 'Magento_ImportExport::export';

    public function __construct(
        Context $context,
        private readonly JsonFactory $resultJsonFactory,
        private readonly ExportFactory $exportFactory,
        private readonly EntityFiltersProviderInterface $filtersProvider
    ) {
        parent::__construct($context);
    }

    public function execute(): ResultInterface
    {
        $result = $this->resultJsonFactory->create();
        $entity = (string) $this->getRequest()->getParam('entity', '');

        if ($entity === '') {
            return $result->setData(['error' => (string) __('Choose an entity type first.')]);
        }

        try {
            $export = $this->exportFactory->create();
            $export->setData(['entity' => $entity]);

            $filters = [];
            foreach ($this->filtersProvider->getFilters($export) as $attribute) {
                $filters[] = $this->describe($attribute);
            }

            // Attribute label, then code — the order core sorts the grid by.
            usort($filters, static fn (array $a, array $b): int => strcmp($a['label'], $b['label']));

            return $result->setData(['filters' => $filters]);
        } catch (\Exception $e) {
            return $result->setData(['error' => $e->getMessage()]);
        }
    }

    /**
     * @return array{id: string, code: string, label: string, type: string, options: array<int, array{value: string, label: string}>}
     */
    private function describe(Attribute $attribute): array
    {
        $type = $this->filterType($attribute);

        return [
            'id' => (string) $attribute->getAttributeId(),
            'code' => (string) $attribute->getAttributeCode(),
            'label' => (string) ($attribute->getFrontendLabel() ?: $attribute->getAttributeCode()),
            'type' => $type,
            'options' => in_array($type, [Export::FILTER_TYPE_SELECT, Export::FILTER_TYPE_MULTISELECT], true)
                ? $this->options($attribute)
                : [],
        ];
    }

    /**
     * An attribute core cannot type is skipped rather than fatal: core's own
     * grid renders "Unknown attribute filter type" in the cell and carries on,
     * and one odd attribute should not cost the whole entity its filters.
     */
    private function filterType(Attribute $attribute): string
    {
        try {
            return Export::getAttributeFilterType($attribute);
        } catch (\Exception) {
            return Export::FILTER_TYPE_INPUT;
        }
    }

    /**
     * @return array<int, array{value: string, label: string}>
     */
    private function options(Attribute $attribute): array
    {
        $raw = $attribute->getFilterOptions();

        if (!$raw) {
            $raw = $attribute->usesSource() ? $attribute->getSource()->getAllOptions() : [];
        }

        $options = [];

        foreach ($raw as $key => $option) {
            // getFilterOptions() is a value => label map; getAllOptions() is a
            // list of {value, label}. Both reach here.
            $value = is_array($option) ? ($option['value'] ?? '') : $key;
            $label = is_array($option) ? ($option['label'] ?? '') : $option;

            if ($value === '' || is_array($value)) {
                continue;
            }

            $options[] = ['value' => (string) $value, 'label' => (string) $label];
        }

        return $options;
    }
}
