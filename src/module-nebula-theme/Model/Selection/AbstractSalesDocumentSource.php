<?php

declare(strict_types=1);

namespace Nebula\Theme\Model\Selection;

use Magento\Backend\Model\UrlInterface;
use Magento\Framework\Data\Collection\AbstractDb;
use Magento\Framework\ObjectManagerInterface;
use Magento\Framework\Pricing\PriceCurrencyInterface;
use Nebula\Component\Api\V1\JumpSourceInterface;
use Nebula\Component\Api\V1\SelectionSourceInterface;

/**
 * The query half of an invoice, shipment or credit memo lookup, written once.
 *
 * Support staff are handed a document number and nothing else. Which of the three grids it belongs
 * to is a thing they have to already know, and the palette is the place to stop having to.
 *
 * All three read a `sales_*_grid` table, which is flat, indexed on the columns anyone searches, and
 * already carries the order number and the customer name beside the document number. Reaching the
 * same facts from `sales_invoice` would mean a join per document type.
 *
 * THE ONE CAVEAT, and it is the grid tables' rather than ours: they are written by the sales grid
 * indexer. Magento ships `dev/grid/async_indexing` OFF, so a document appears the moment it is
 * created, which is what makes this safe by default. On an install that has turned async indexing
 * ON, a document created seconds ago is not in the table yet and the palette will not find it. That
 * is the same staleness the admin's own invoice grid has, so the palette and the grid agree, which
 * is the property worth having: a launcher that disagrees with the screen it links to is worse than
 * one that is occasionally behind.
 *
 * Subclasses declare only what differs: the collection, the destination, the permission, and which
 * columns make a row recognisable. The search, the paging, the exclude handling and the ACL
 * accessor are here, because that is the part where a copy drifts.
 */
abstract class AbstractSalesDocumentSource implements SelectionSourceInterface, JumpSourceInterface
{
    /**
     * Two of the three grid collections are virtualTypes of `SearchResult` rather than classes, so
     * there is no generated factory to inject and the collection has to be created by name. This is
     * the seam `NebulaGrid\Model\DataProvider\CollectionProvider` already uses for exactly the same
     * reason; it is not a second way of doing things.
     */
    public function __construct(
        private readonly ObjectManagerInterface $objectManager,
        protected readonly UrlInterface $urlBuilder,
        private readonly PriceCurrencyInterface $priceCurrency
    ) {
    }

    /** The grid collection to read, by class or virtualType name. */
    abstract protected function getCollectionName(): string;

    /** Columns a typed term is matched against, any one of which may hit. */
    abstract protected function getSearchColumns(): array;

    /**
     * One row, presented. Implementations return at least `label`, `meta` and `url`; the palette
     * needs all three and a picker ignores the last two.
     *
     * @param \Magento\Framework\DataObject $document
     * @return array<string, mixed>
     */
    abstract protected function row($document): array;

    /**
     * @param array<int, string|int> $exclude document entity ids
     * @return array<int, array<string, mixed>>
     */
    public function search(string $query, int $page, int $pageSize, array $exclude): array
    {
        $collection = $this->collection();
        $columns = $this->getSearchColumns();

        // One OR group per term, ANDed together, so "lovelace 0001" must be both. A single LIKE
        // over the concatenation would be neither.
        foreach ($this->terms($query) as $term) {
            $like = ['like' => '%' . $term . '%'];
            $collection->addFieldToFilter($columns, array_fill(0, count($columns), $like));
        }

        $excludeIds = $this->ids($exclude);
        if ($excludeIds !== []) {
            $collection->addFieldToFilter('entity_id', ['nin' => $excludeIds]);
        }

        // Newest first. A number that matches several documents almost always wants the recent one,
        // and relevance across a zero-padded string is a score nobody can predict.
        $collection->setOrder('entity_id', 'DESC');
        $collection->setPageSize($pageSize);
        $collection->setCurPage(max(1, $page));

        return $this->rows($collection);
    }

    /**
     * @param array<int, string|int> $values document entity ids
     * @return array<int, array<string, mixed>>
     */
    public function resolve(array $values): array
    {
        $ids = $this->ids($values);
        if ($ids === []) {
            return [];
        }

        $collection = $this->collection();
        $collection->addFieldToFilter('entity_id', ['in' => $ids]);

        return $this->rows($collection);
    }

    /**
     * @param int $id document entity id
     * @return array<int, array<string, mixed>>
     */
    public function findById(int $id): array
    {
        return $this->resolve([$id]);
    }

    /**
     * Documents whose own increment id is exactly the term, padding included.
     *
     * @param string $term
     * @return array<int, array<string, mixed>>
     */
    public function findByNumber(string $term): array
    {
        $collection = $this->collection();
        $collection->addFieldToFilter('increment_id', $term);
        $collection->setOrder('entity_id', 'DESC');

        return $this->rows($collection);
    }

    protected function collection(): AbstractDb
    {
        /** @var AbstractDb $collection */
        $collection = $this->objectManager->create($this->getCollectionName());

        return $collection;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function rows(AbstractDb $collection): array
    {
        $rows = [];
        foreach ($collection as $document) {
            $rows[] = $this->row($document);
        }

        return $rows;
    }

    /**
     * The order this document belongs to, as the sub-line's first fact. It is the number the
     * customer quotes when the document number means nothing to them.
     */
    protected function orderLabel(string $orderIncrementId): string
    {
        return $orderIncrementId !== '' ? (string) __('Order #%1', $orderIncrementId) : '';
    }

    /**
     * A document total, in the currency the document itself is denominated in.
     *
     * `$currencyCode` empty means base currency, which is correct for a credit memo read off
     * `base_grand_total` and wrong for an invoice read off `grand_total` — hence the argument
     * rather than a single rule here.
     */
    protected function formatPrice(mixed $amount, string $currencyCode = ''): string
    {
        if ($amount === null || $amount === '') {
            return '';
        }

        return (string) $this->priceCurrency->format(
            (float) $amount,
            false,
            PriceCurrencyInterface::DEFAULT_PRECISION,
            null,
            $currencyCode !== '' ? $currencyCode : null
        );
    }

    /**
     * @param array<int, string> $parts
     */
    protected function meta(array $parts): string
    {
        return implode(' · ', array_filter($parts, static fn (string $p): bool => $p !== ''));
    }

    /**
     * @return array<int, string>
     */
    protected function terms(string $query): array
    {
        $parts = preg_split('/\s+/u', trim($query)) ?: [];

        return array_values(array_filter($parts, static fn (string $t): bool => $t !== ''));
    }

    /**
     * @param array<int, string|int> $values
     * @return array<int, int>
     */
    protected function ids(array $values): array
    {
        $ids = array_map('intval', $values);

        return array_values(array_unique(array_filter($ids, static fn (int $id): bool => $id > 0)));
    }
}
