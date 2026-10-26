<?php

declare(strict_types=1);

namespace Nebula\LandingPage\Model\Export;

use Magento\Eav\Model\Entity\Attribute;
use Magento\Eav\Model\Entity\AttributeFactory;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Data\Collection as DataCollection;
use Magento\Framework\Exception\LocalizedException;
use Magento\ImportExport\Model\Export\AbstractEntity;
use Magento\ImportExport\Model\Export\Factory;
use Magento\ImportExport\Model\Export;
use Magento\ImportExport\Model\ResourceModel\CollectionByPagesIteratorFactory;
use Magento\Store\Model\StoreManagerInterface;
use Nebula\LandingPage\Api\V1\Data\LandingPageInterface;
use Nebula\LandingPage\Model\CampaignTime;
use Nebula\LandingPage\Model\Csv\PageRow;
use Nebula\LandingPage\Model\Csv\StoreCodes;
use Nebula\LandingPage\Model\ResourceModel\LandingPage\Collection;
use Nebula\LandingPage\Model\ResourceModel\LandingPage\CollectionFactory;

/**
 * System > Export entity for landing pages, writing the same columns the import reads.
 *
 * The URL key and the two relation columns are always exported, because without them a file
 * cannot be imported again. Every other column can be excluded or filtered on the export screen.
 */
class LandingPage extends AbstractEntity
{
    public const ENTITY_CODE = 'nebula_landing_page';

    /** @var string[] */
    protected $_permanentAttributes = [
        LandingPageInterface::URL_KEY,
        PageRow::STORE_URL_KEYS,
        PageRow::HUB_PAGES,
    ];

    /** Columns offered on the export screen, each with the backend type that picks its filter. */
    private const FILTERABLE = [
        LandingPageInterface::URL_KEY => 'varchar',
        LandingPageInterface::TITLE => 'varchar',
        LandingPageInterface::HEADING => 'varchar',
        LandingPageInterface::IS_ACTIVE => 'select',
        PageRow::STORE_CODES => 'select',
        LandingPageInterface::LAYOUT => 'varchar',
        LandingPageInterface::DISPLAY_MODE => 'select',
        LandingPageInterface::CONTENT => 'text',
        LandingPageInterface::SKU_LIST => 'text',
        LandingPageInterface::HUB_TITLE => 'varchar',
        LandingPageInterface::ROBOTS => 'varchar',
        LandingPageInterface::CANONICAL_MODE => 'select',
        LandingPageInterface::CANONICAL_URL => 'varchar',
        LandingPageInterface::META_TITLE => 'varchar',
        LandingPageInterface::META_DESCRIPTION => 'text',
        LandingPageInterface::META_KEYWORDS => 'varchar',
        LandingPageInterface::ACTIVE_FROM => 'datetime',
        LandingPageInterface::ACTIVE_TO => 'datetime',
        LandingPageInterface::WINDOW_REDIRECT_TYPE => 'select',
        LandingPageInterface::WINDOW_REDIRECT_TARGET => 'varchar',
    ];

    /** Columns that filter by exact match, the rest by containing text. */
    private const EXACT = [
        LandingPageInterface::IS_ACTIVE,
        LandingPageInterface::DISPLAY_MODE,
        LandingPageInterface::CANONICAL_MODE,
        LandingPageInterface::WINDOW_REDIRECT_TYPE,
    ];

    public function __construct(
        ScopeConfigInterface $scopeConfig,
        StoreManagerInterface $storeManager,
        Factory $collectionFactory,
        CollectionByPagesIteratorFactory $resourceColFactory,
        private readonly AttributeFactory $attributeFactory,
        private readonly CollectionFactory $pageCollectionFactory,
        private readonly PageRow $pageRow,
        private readonly StoreCodes $storeCodes,
        private readonly CampaignTime $campaignTime,
        array $data = []
    ) {
        parent::__construct($scopeConfig, $storeManager, $collectionFactory, $resourceColFactory, $data);
    }

    public function getEntityTypeCode(): string
    {
        return self::ENTITY_CODE;
    }

    public function export(): string
    {
        $writer = $this->getWriter();
        $writer->setHeaderCols($this->_getHeaderColumns());

        $collection = $this->_getEntityCollection();
        $hubKeys = $this->urlKeysById();
        $codeById = $this->storeCodes->codeById();

        foreach ($collection as $page) {
            /** @var LandingPageInterface $page */
            $writer->writeRow($this->exportRow($page, $codeById, $hubKeys));
            $this->_processedEntitiesCount++;
        }

        return $writer->getContents();
    }

    /**
     * @param LandingPageInterface $item
     */
    public function exportItem($item): void
    {
        $this->getWriter()->writeRow(
            $this->exportRow($item, $this->storeCodes->codeById(), $this->urlKeysById())
        );
    }

    /**
     * Built as Attribute objects because the export screen's filter grid is typed to them; they
     * are never saved. Provider columns are offered as text columns, so they can be chosen for the
     * file but have no filter behind them.
     */
    public function getAttributeCollection(): DataCollection
    {
        $collection = $this->_attributeCollection;
        if ($collection->count() > 0) {
            return $collection;
        }

        $id = 0;
        $providerColumns = array_diff($this->pageRow->columns(), PageRow::COLUMNS);
        $columns = self::FILTERABLE + array_fill_keys($providerColumns, 'varchar');

        foreach ($columns as $code => $type) {
            /** @var Attribute $attribute */
            $attribute = $this->attributeFactory->create();
            $attribute->setData([
                'attribute_id' => ++$id,
                'attribute_code' => $code,
                'frontend_label' => $this->label($code),
                'backend_type' => $type,
                'frontend_input' => $type === 'select' ? 'select' : 'text',
            ]);
            if ($type === 'select') {
                $attribute->setData('filter_options', $this->filterOptions($code));
            }
            $collection->addItem($attribute);
        }

        return $collection;
    }

    /**
     * @return string[]
     */
    protected function _getHeaderColumns(): array
    {
        $chosen = $this->_getExportAttributeCodes();

        return array_values(array_filter(
            $this->pageRow->columns(),
            fn (string $column): bool => in_array($column, $this->_permanentAttributes, true)
                || in_array($column, $chosen, true)
        ));
    }

    protected function _getEntityCollection(): Collection
    {
        $collection = $this->pageCollectionFactory->create();
        $filters = $this->_parameters[Export::FILTER_ELEMENT_GROUP] ?? [];

        foreach ($filters as $code => $value) {
            if (!isset(self::FILTERABLE[$code]) || $value === '' || $value === null || $value === []) {
                continue;
            }
            $this->applyFilter($collection, (string) $code, $value);
        }

        return $collection;
    }

    /**
     * @param string|string[] $value
     */
    private function applyFilter(Collection $collection, string $code, mixed $value): void
    {
        if ($code === PageRow::STORE_CODES) {
            $storeId = $this->storeCodes->idByCode()[(string) $value] ?? null;
            if ($storeId === null) {
                throw new LocalizedException(__('Unknown store view code: %1.', (string) $value));
            }
            $collection->addStoreFilter($storeId);

            return;
        }

        $field = 'main_table.' . $code;

        if (self::FILTERABLE[$code] === 'datetime') {
            $this->applyDateRange($collection, $field, (array) $value);
        } elseif (in_array($code, self::EXACT, true)) {
            $collection->addFieldToFilter($field, (string) $value);
        } else {
            $collection->addFieldToFilter($field, ['like' => '%' . $value . '%']);
        }
    }

    /**
     * @param string[] $range from and to, either may be empty
     */
    private function applyDateRange(Collection $collection, string $field, array $range): void
    {
        [$from, $to] = array_pad(array_values($range), 2, '');

        if (trim((string) $from) !== '') {
            $collection->addFieldToFilter($field, ['gteq' => $this->campaignTime->toUtc((string) $from, $field)]);
        }
        if (trim((string) $to) !== '') {
            $collection->addFieldToFilter($field, ['lteq' => $this->campaignTime->toUtc((string) $to . ' 23:59:59', $field)]);
        }
    }

    /**
     * @param array<int, string> $codeById
     * @param array<int, string> $urlKeyById
     * @return array<string, string>
     */
    private function exportRow(LandingPageInterface $page, array $codeById, array $urlKeyById): array
    {
        $hubKeys = array_values(array_filter(array_map(
            static fn (int $id): string => $urlKeyById[$id] ?? '',
            $page->getHubPageIds()
        )));

        return array_intersect_key(
            $this->pageRow->fromPage($page, $codeById, $hubKeys),
            array_flip($this->_getHeaderColumns())
        );
    }

    /**
     * @return array<int, string>
     */
    private function urlKeysById(): array
    {
        $select = $this->pageCollectionFactory->create()->getSelect()
            ->reset(\Magento\Framework\DB\Select::COLUMNS)
            ->columns([LandingPageInterface::PAGE_ID, LandingPageInterface::URL_KEY]);

        return array_map('strval', $select->getConnection()->fetchPairs($select));
    }

    /**
     * @return array<string, \Magento\Framework\Phrase|string>
     */
    private function filterOptions(string $code): array
    {
        return match ($code) {
            LandingPageInterface::IS_ACTIVE => ['1' => __('Enabled'), '0' => __('Disabled')],
            LandingPageInterface::DISPLAY_MODE => $this->identityOptions([
                LandingPageInterface::DISPLAY_MODE_CONTENT,
                LandingPageInterface::DISPLAY_MODE_PRODUCTS,
                LandingPageInterface::DISPLAY_MODE_BOTH,
            ]),
            LandingPageInterface::CANONICAL_MODE => $this->identityOptions([
                LandingPageInterface::CANONICAL_SELF,
                LandingPageInterface::CANONICAL_NONE,
                LandingPageInterface::CANONICAL_CUSTOM,
            ]),
            LandingPageInterface::WINDOW_REDIRECT_TYPE => $this->identityOptions(['301', '302']),
            PageRow::STORE_CODES => $this->identityOptions(array_keys($this->storeCodes->idByCode())),
            default => [],
        };
    }

    /**
     * @param string[] $values
     * @return array<string, string>
     */
    private function identityOptions(array $values): array
    {
        return array_combine($values, $values);
    }

    private function label(string $code): string
    {
        return ucfirst(str_replace('_', ' ', $code));
    }
}
