<?php

declare(strict_types=1);

namespace Nebula\System\Block\Adminhtml\ImportExport;

use Magento\Framework\Data\Form\FormKey;
use Magento\Framework\View\Element\Template;
use Magento\Framework\View\Element\Template\Context;
use Magento\ImportExport\Model\Import as ImportModel;
use Magento\ImportExport\Model\Source\Import\Behavior\Factory as BehaviorFactory;
use Magento\ImportExport\Model\Source\Import\EntityFactory;

/**
 * The Import page.
 *
 * A block plus a template rather than a NebulaForm, because this is a wizard
 * and not a record editor: nothing is loaded, nothing is saved, and the two
 * buttons are Check Data and — only once a file has passed — Import.
 *
 * Everything the page posts is core's. The field names are `Import`'s own
 * constants, and the two endpoints are `adminhtml/import/validate` and
 * `adminhtml/import/start`, so the controllers are untouched.
 *
 * What core does with a hidden iframe and a global `varienImport` object, this
 * does with fetch and an Alpine component; see ts/components/import-wizard.ts
 * for why the response still has to be read the way it is.
 */
class Import extends Template
{
    public function __construct(
        Context $context,
        private readonly ImportModel $importModel,
        private readonly EntityFactory $entityFactory,
        private readonly BehaviorFactory $behaviorFactory,
        private readonly FormKey $formKey,
        array $data = []
    ) {
        parent::__construct($context, $data);
        $this->setTemplate('Nebula_System::importexport/import.phtml');
    }

    /**
     * Entity types, as core's own source offers them.
     *
     * @return array<int, array{value: string, label: string}>
     */
    public function getEntityOptions(): array
    {
        $options = [];

        foreach ($this->entityFactory->create()->toOptionArray() as $option) {
            if (!is_array($option) || ($option['value'] ?? '') === '') {
                continue;
            }

            $options[] = ['value' => (string) $option['value'], 'label' => (string) $option['label']];
        }

        return $options;
    }

    /**
     * Behaviour options and notes, per entity.
     *
     * Core renders one behaviour fieldset per distinct behaviour *class* and
     * shows whichever matches the chosen entity, which is why its markup has
     * several disabled selects in it. One select whose options change says the
     * same thing, and posts the same `behavior` field.
     *
     * @return array<string, array{options: array<int, array{value: string, label: string}>, notes: array<string, string>}>
     */
    public function getBehaviourMap(): array
    {
        $unique = $this->importModel->getUniqueEntityBehaviors();
        $map = [];

        foreach ($this->importModel->getEntityBehaviors() as $entityCode => $behaviour) {
            $code = (string) ($behaviour['code'] ?? '');
            $class = $unique[$code] ?? null;

            if ($class === null) {
                continue;
            }

            $options = [];
            foreach ($this->behaviorFactory->create($class)->toOptionArray() as $option) {
                if (!is_array($option)) {
                    continue;
                }
                $options[] = ['value' => (string) $option['value'], 'label' => (string) $option['label']];
            }

            $map[(string) $entityCode] = [
                'options' => $options,
                'notes' => array_map('strval', (array) ($behaviour['notes'] ?? [])),
            ];
        }

        return $map;
    }

    /**
     * @return array<int, array{value: string, label: string}>
     */
    public function getValidationStrategyOptions(): array
    {
        return [
            ['value' => 'validation-stop-on-errors', 'label' => (string) __('Stop on Error')],
            ['value' => 'validation-skip-errors', 'label' => (string) __('Skip error entries')],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function getWizardConfig(): array
    {
        return [
            'validateUrl' => $this->getUrl('adminhtml/import/validate'),
            'startUrl' => $this->getUrl('adminhtml/import/start'),
            'sampleUrlTemplate' => $this->getUrl('adminhtml/import/download', ['filename' => '--entity--']),
            'formKey' => $this->formKey->getFormKey(),
            'behaviours' => $this->getBehaviourMap(),
            'fields' => [
                'file' => ImportModel::FIELD_NAME_SOURCE_FILE,
                'importIds' => ImportModel::FIELD_IMPORT_IDS,
                'historyId' => '_import_history_id',
            ],
            'labels' => [
                'checking' => (string) __('Checking data…'),
                'importing' => (string) __('Importing…'),
                'noFile' => (string) __('Please choose a file to import.'),
                'invalidResponse' => (string) __('The server sent a response this page could not read.'),
            ],
        ];
    }

    /**
     * Field names, so the template never spells one out.
     *
     * @return array<string, string>
     */
    public function getFieldNames(): array
    {
        return [
            'entity' => 'entity',
            'behavior' => 'behavior',
            'validationStrategy' => ImportModel::FIELD_NAME_VALIDATION_STRATEGY,
            'allowedErrorCount' => ImportModel::FIELD_NAME_ALLOWED_ERROR_COUNT,
            'fieldSeparator' => ImportModel::FIELD_FIELD_SEPARATOR,
            'multipleValueSeparator' => ImportModel::FIELD_FIELD_MULTIPLE_VALUE_SEPARATOR,
            'emptyAttributeValue' => ImportModel::FIELD_EMPTY_ATTRIBUTE_VALUE_CONSTANT,
            'fieldsEnclosure' => ImportModel::FIELDS_ENCLOSURE,
            'file' => ImportModel::FIELD_NAME_SOURCE_FILE,
            'imagesDir' => ImportModel::FIELD_NAME_IMG_FILE_DIR,
            'importIds' => ImportModel::FIELD_IMPORT_IDS,
            'historyId' => '_import_history_id',
        ];
    }

    public function getMultipleValueSeparatorDefault(): string
    {
        return ImportModel::DEFAULT_GLOBAL_MULTI_VALUE_SEPARATOR;
    }

    public function getEmptyAttributeValueDefault(): string
    {
        return ImportModel::DEFAULT_EMPTY_ATTRIBUTE_VALUE_CONSTANT;
    }

    public function getFormKeyValue(): string
    {
        return $this->formKey->getFormKey();
    }
}
