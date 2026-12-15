<?php

declare(strict_types=1);

namespace Nebula\System\Block\Adminhtml\ImportExport;

use Magento\Framework\Data\Form\FormKey;
use Magento\Framework\View\Element\Template;
use Magento\Framework\View\Element\Template\Context;
use Magento\ImportExport\Model\Export as ExportModel;
use Magento\ImportExport\Model\Source\Export\FormatFactory;
use Magento\ImportExport\Model\Source\Import\EntityFactory;

/**
 * The Export page.
 *
 * A settings form plus a filter table whose rows are the chosen entity's
 * attributes. The attribute list is fetched as JSON from
 * `nebulasystem/export/filters` and rendered here, rather than injecting the
 * HTML of core's `Export\Filter` grid — the rows are not records and the cells
 * are inputs, so a legacy grid's markup would be a visible seam in the middle
 * of the page for as long as it lived.
 *
 * The export itself still posts to core's `adminhtml/export/export`, and it
 * posts the way core's does: entity and file format travel in the *route*,
 * `export_filter[<code>]` and `skip_attr[]` in the body.
 */
class Export extends Template
{
    public function __construct(
        Context $context,
        private readonly EntityFactory $entityFactory,
        private readonly FormatFactory $formatFactory,
        private readonly FormKey $formKey,
        array $data = []
    ) {
        parent::__construct($context, $data);
        $this->setTemplate('Nebula_System::importexport/export.phtml');
    }

    /**
     * @return array<int, array{value: string, label: string}>
     */
    public function getEntityOptions(): array
    {
        return $this->toOptions($this->entityFactory->create()->toOptionArray());
    }

    /**
     * @return array<int, array{value: string, label: string}>
     */
    public function getFormatOptions(): array
    {
        return $this->toOptions($this->formatFactory->create()->toOptionArray());
    }

    /**
     * @return array<string, mixed>
     */
    public function getWizardConfig(): array
    {
        return [
            'filtersUrl' => $this->getUrl('nebulasystem/export/filters'),
            // Core appends `entity/<e>/file_format/<f>` to the action, so the
            // base has to be the bare route rather than a keyed URL with the
            // segments already on it.
            'exportUrl' => $this->getUrl('adminhtml/export/export'),
            'fields' => [
                'filterGroup' => ExportModel::FILTER_ELEMENT_GROUP,
                'skip' => ExportModel::FILTER_ELEMENT_SKIP,
                'enclosure' => ExportModel::FIELDS_ENCLOSURE,
            ],
            'labels' => [
                'loading' => (string) __('Loading attributes…'),
                'noEntity' => (string) __('Choose an entity type to see its attributes.'),
                'failed' => (string) __('The attribute list could not be loaded.'),
            ],
        ];
    }

    public function getFilterGroupName(): string
    {
        return ExportModel::FILTER_ELEMENT_GROUP;
    }

    public function getSkipName(): string
    {
        return ExportModel::FILTER_ELEMENT_SKIP;
    }

    public function getEnclosureName(): string
    {
        return ExportModel::FIELDS_ENCLOSURE;
    }

    public function getFormKeyValue(): string
    {
        return $this->formKey->getFormKey();
    }

    /**
     * @param array<int, mixed> $raw
     * @return array<int, array{value: string, label: string}>
     */
    private function toOptions(array $raw): array
    {
        $options = [];

        foreach ($raw as $option) {
            if (!is_array($option) || ($option['value'] ?? '') === '') {
                continue;
            }

            $options[] = ['value' => (string) $option['value'], 'label' => (string) $option['label']];
        }

        return $options;
    }
}
