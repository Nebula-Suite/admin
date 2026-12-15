<?php

declare(strict_types=1);

namespace Nebula\LandingPage\Model\Import;

use Magento\Framework\App\ResourceConnection;
use Magento\Framework\Json\Helper\Data as JsonHelper;
use Magento\Framework\Stdlib\StringUtils;
use Magento\ImportExport\Model\Import;
use Magento\ImportExport\Model\Import\AbstractEntity;
use Magento\ImportExport\Model\Import\ErrorProcessing\ProcessingErrorAggregatorInterface;
use Magento\ImportExport\Model\ImportFactory;
use Magento\ImportExport\Model\ResourceModel\Helper;
use Nebula\Form\Model\Form\SavePipeline;
use Nebula\LandingPage\Api\V1\Data\LandingPageInterface;
use Nebula\LandingPage\Api\V1\LandingPageRepositoryInterface;
use Nebula\LandingPage\Model\Csv\PageRow;
use Nebula\LandingPage\Model\Csv\StoreCodes;
use Nebula\LandingPage\Model\LandingPageFactory;
use Nebula\LandingPage\Model\ResourceModel\LandingPage\CollectionFactory;
use Nebula\LandingPage\Model\SavePayload;
use Magento\Framework\App\Config\ScopeConfigInterface;

/**
 * System > Import entity for landing pages.
 *
 * Rows are validated by "Check Data" and saved through the form save pipeline (so
 * nebula_form_save_before and _after fire per row, as on the edit form) and the page repository, so a
 * CSV row goes through the same URL key rules, rewrite collision check and store scoping as a form save. A
 * failed row is reported with its line number and the others still import.
 *
 * Hub pages are written in a second pass once every row of the file is saved, because a hub may
 * list a page that only exists after this import.
 */
class LandingPage extends AbstractEntity
{
    public const ENTITY_CODE = 'nebula_landing_page';

    private const FORM_ID = 'nebula_landing_page_edit';
    private const ERROR_INVALID = 'nebulaLandingPageInvalid';
    private const ERROR_AMBIGUOUS = 'nebulaLandingPageAmbiguous';
    private const ERROR_MISSING = 'nebulaLandingPageMissing';
    private const ERROR_DUPLICATE = 'nebulaLandingPageDuplicate';
    private const ERROR_SAVE = 'nebulaLandingPageSave';
    private const ERROR_HUB = 'nebulaLandingPageHub';

    protected $masterAttributeCode = LandingPageInterface::URL_KEY;

    /** @var string[] */
    protected $_permanentAttributes = [LandingPageInterface::URL_KEY];

    /** @var string[] */
    protected $validColumnNames = [];

    /** @var array<string, array{0: int, 1: string[]}> default URL key => row number and hub keys */
    private array $pendingHubs = [];

    /** @var array<string, int> default URL key => row number that first used it */
    private array $seenKeys = [];

    /** @var array<string, int>|null */
    private ?array $storeIdByCode = null;

    public function __construct(
        StringUtils $string,
        ScopeConfigInterface $scopeConfig,
        ImportFactory $importFactory,
        Helper $resourceHelper,
        ResourceConnection $resource,
        ProcessingErrorAggregatorInterface $errorAggregator,
        private readonly PageRow $pageRow,
        private readonly StoreCodes $storeCodes,
        private readonly SavePayload $payload,
        private readonly LandingPageRepositoryInterface $repository,
        private readonly LandingPageFactory $pageFactory,
        private readonly CollectionFactory $collectionFactory,
        private readonly SavePipeline $savePipeline,
        array $data = []
    ) {
        parent::__construct(
            $string,
            $scopeConfig,
            $importFactory,
            $resourceHelper,
            $resource,
            $errorAggregator,
            $data
        );
        $this->validColumnNames = $pageRow->columns();
    }

    public function getEntityTypeCode(): string
    {
        return self::ENTITY_CODE;
    }

    /**
     * @param array<string, mixed> $rowData
     * @param int $rowNumber
     */
    public function validateRow(array $rowData, $rowNumber): bool
    {
        if (isset($this->_validatedRows[$rowNumber])) {
            return !$this->getErrorAggregator()->isRowInvalid($rowNumber);
        }
        $this->_validatedRows[$rowNumber] = true;

        $key = $this->pageRow->identity($rowData);
        $ids = $key === '' ? [] : $this->pageIdsByUrlKey($key);
        $deleting = $this->getBehavior() === Import::BEHAVIOR_DELETE;

        if ($key !== '' && isset($this->seenKeys[$key]) && $this->seenKeys[$key] !== $rowNumber) {
            $this->addRowError(self::ERROR_DUPLICATE, $rowNumber, LandingPageInterface::URL_KEY, (string) __(
                'The URL key "%1" is already used by line %2 of this file.',
                $key,
                $this->seenKeys[$key] + 2
            ));
        }
        if ($key !== '') {
            $this->seenKeys[$key] ??= $rowNumber;
        }

        if (count($ids) > 1) {
            $this->addRowError(self::ERROR_AMBIGUOUS, $rowNumber, LandingPageInterface::URL_KEY, (string) __(
                'More than one page has the URL key "%1", so the row cannot tell which to use.',
                $key
            ));
        } elseif ($deleting) {
            if ($key === '' || $ids === []) {
                $this->addRowError(self::ERROR_MISSING, $rowNumber, LandingPageInterface::URL_KEY, (string) __(
                    'No page has the URL key "%1".',
                    $key
                ));
            }
        } else {
            foreach ($this->pageRow->errors($rowData, $this->storeIds(), $ids === []) as $column => $message) {
                $this->addRowError(self::ERROR_INVALID, $rowNumber, $column, $message);
            }
        }

        return !$this->getErrorAggregator()->isRowInvalid($rowNumber);
    }

    /**
     * Magento only validates the rows that follow a row with a value in the key column, so a row
     * without a URL key at the top of the file is skipped without a word. Name those rows.
     */
    public function validateData()
    {
        $errors = parent::validateData();

        $source = $this->getSource();
        $source->rewind();
        while ($source->valid()) {
            $rowNumber = $source->key();
            if ($this->pageRow->identity($source->current()) === '' && !$errors->isRowInvalid($rowNumber)) {
                $this->addRowError(self::ERROR_INVALID, $rowNumber, LandingPageInterface::URL_KEY, (string) __(
                    'The URL key is required to identify the page.'
                ));
            }
            $source->next();
        }

        return $errors;
    }

    protected function _importData(): bool
    {
        $deleting = $this->getBehavior() === Import::BEHAVIOR_DELETE;
        $created = [];
        $updated = [];
        $deleted = [];

        while ($bunch = $this->_dataSourceModel->getNextUniqueBunch($this->getIds())) {
            foreach ($bunch as $rowNumber => $row) {
                if (!$this->validateRow($row, $rowNumber)) {
                    continue;
                }

                try {
                    $key = $this->pageRow->identity($row);
                    $ids = $this->pageIdsByUrlKey($key);

                    if ($deleting) {
                        $this->repository->delete($this->repository->getById($ids[0]));
                        $deleted[] = $ids[0];
                        continue;
                    }

                    $page = $ids === [] ? $this->pageFactory->create() : $this->repository->getById($ids[0]);
                    $hubKeys = $this->pageRow->hubKeys($row);
                    $post = $this->pageRow->toPost($row, $this->storeIds(), $ids === [] ? null : $page, null);
                    $this->savePipeline->around(
                        self::FORM_ID,
                        $post,
                        ['entityId' => $ids[0] ?? null],
                        function (array $data) use ($page): array {
                            $this->payload->applyTo($page, $data);
                            $this->repository->save($page);

                            return ['entityId' => (int) $page->getPageId()];
                        }
                    );

                    if ($hubKeys !== null) {
                        $this->pendingHubs[$key] = [$rowNumber, $hubKeys];
                    }
                    if ($ids === []) {
                        $created[] = (int) $page->getPageId();
                    } else {
                        $updated[] = (int) $page->getPageId();
                    }
                } catch (\Exception $e) {
                    $this->addRowError(self::ERROR_SAVE, $rowNumber, null, $e->getMessage());
                }
            }
        }

        $this->importHubs();
        $this->updateItemsCounterStats($created, $updated, $deleted);

        return true;
    }

    /**
     * Point each hub at the pages its file row named, now that every page of the file exists.
     */
    private function importHubs(): void
    {
        foreach ($this->pendingHubs as $key => [$rowNumber, $hubKeys]) {
            try {
                $hubIds = [];
                foreach ($hubKeys as $hubKey) {
                    $found = $this->pageIdsByUrlKey($hubKey);
                    if (count($found) !== 1) {
                        throw new \InvalidArgumentException((string) __(
                            'Hub page "%1" matches %2 pages, expected exactly one.',
                            $hubKey,
                            count($found)
                        ));
                    }
                    $hubIds[] = $found[0];
                }

                $page = $this->repository->getById($this->pageIdsByUrlKey($key)[0]);
                $page->setHubPageIds($hubIds);
                $this->repository->save($page);
            } catch (\Exception $e) {
                $this->addRowError(self::ERROR_HUB, $rowNumber, PageRow::HUB_PAGES, $e->getMessage());
            }
        }
        $this->pendingHubs = [];
    }

    /**
     * @return int[]
     */
    private function pageIdsByUrlKey(string $urlKey): array
    {
        $collection = $this->collectionFactory->create();
        $collection->addFieldToFilter('main_table.' . LandingPageInterface::URL_KEY, $urlKey);

        return array_map('intval', $collection->getAllIds());
    }

    /**
     * @return array<string, int>
     */
    private function storeIds(): array
    {
        return $this->storeIdByCode ??= $this->storeCodes->idByCode();
    }
}
