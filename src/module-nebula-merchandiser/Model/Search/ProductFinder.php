<?php

declare(strict_types=1);

namespace Nebula\Merchandiser\Model\Search;

use Magento\Catalog\Model\Product\Attribute\Source\Status;
use Magento\Catalog\Model\Product\Visibility;
use Magento\Catalog\Model\ResourceModel\Product\CollectionFactory as ProductCollectionFactory;
use Nebula\Merchandiser\Model\Stock\Salability;
use Nebula\Merchandiser\Model\Stock\StockColumns;
use Nebula\Theme\ViewModel\ProductThumbnailResolver;

/**
 * Product search for "add to this category".
 *
 * Not `NebulaGrid\Model\Selection\ProductSource`, and the reason is worth
 * writing down: that class is the shared back end for four different pickers
 * and returns no total, no status or visibility filter and no store scope.
 * Teaching it the merchandiser's five switches would change behaviour under
 * every other picker that uses it. So this is a second, narrower reader rather
 * than a wider shared one.
 *
 * The filters are the merchant's, not ours. Disabled and not-visible products
 * are legitimate things to put in a category (a configurable's children, a
 * product staged for launch), so the defaults hide them and the switches show
 * them, rather than the code deciding.
 *
 * ## Two entry points, one query
 *
 * {@see search()} answers a typed query and always searches the whole
 * catalogue: a merchandiser typing a SKU that lives in another branch expects
 * to find it, and narrowing the search would break the one thing search is for.
 * {@see seed()} answers the empty query, and narrows to the category's
 * neighbourhood so that opening the picker offers something related rather than
 * whatever was created most recently. Both run through the same private query,
 * so the include switches, the store scope and the count-before-paging rule
 * cannot drift apart between them.
 */
class ProductFinder
{
    public function __construct(
        private readonly ProductCollectionFactory $collectionFactory,
        private readonly ProductThumbnailResolver $thumbnailResolver,
        private readonly SeedCandidates $candidates,
        private readonly StockColumns $stock,
        private readonly Salability $salability
    ) {
    }

    /**
     * @param list<int> $assignedIds ids already in the category
     * @return array{
     *     items: list<array{
     *         id: int, sku: string, name: string, price: float|null, thumbnail: string,
     *         type_id: string, status: int, visibility: int, assigned: bool,
     *         qty: float|null, in_stock: bool
     *     }>,
     *     total: int, page: int, pageSize: int
     * }
     */
    public function search(
        string $query,
        int $page,
        int $pageSize,
        array $assignedIds,
        bool $includeAssigned,
        bool $includeDisabled,
        bool $includeInvisible,
        int $storeId = 0
    ): array {
        return $this->query(
            $query,
            null,
            $page,
            $pageSize,
            $assignedIds,
            $includeAssigned,
            $includeDisabled,
            $includeInvisible,
            $storeId
        );
    }

    /**
     * What to offer when nothing has been typed: the category's subcategories,
     * else the branch around it, else the catalogue.
     *
     * A scope is only taken if it has something to show *after* the include
     * switches have run, not merely if it has candidates. A category whose
     * siblings are all disabled would otherwise seed an empty picker with no
     * explanation, which reads as a broken page rather than as a filter.
     *
     * The chain is re-resolved for every page rather than remembered between
     * them. It is a pure function of the tree and the switches, so page 2 of a
     * seeded result lands in the scope page 1 did, and the client needs to hand
     * nothing back.
     *
     * @param list<int> $assignedIds ids already in the category
     * @return array{
     *     items: list<array{
     *         id: int, sku: string, name: string, price: float|null, thumbnail: string,
     *         type_id: string, status: int, visibility: int, assigned: bool,
     *         qty: float|null, in_stock: bool
     *     }>,
     *     total: int, page: int, pageSize: int, seedScope: string
     * }
     */
    public function seed(
        int $categoryId,
        int $page,
        int $pageSize,
        array $assignedIds,
        bool $includeAssigned,
        bool $includeDisabled,
        bool $includeInvisible,
        int $storeId = 0
    ): array {
        foreach ([SeedCandidates::SCOPE_SUBCATEGORIES, SeedCandidates::SCOPE_BRANCH] as $scope) {
            $candidateIds = $scope === SeedCandidates::SCOPE_SUBCATEGORIES
                ? $this->candidates->subcategories($categoryId)
                : $this->candidates->branch($categoryId);

            if ($candidateIds === []) {
                continue;
            }

            $result = $this->query(
                '',
                $candidateIds,
                $page,
                $pageSize,
                $assignedIds,
                $includeAssigned,
                $includeDisabled,
                $includeInvisible,
                $storeId
            );

            if ($result['total'] > 0) {
                return $result + ['seedScope' => $scope];
            }
        }

        return $this->query(
            '',
            null,
            $page,
            $pageSize,
            $assignedIds,
            $includeAssigned,
            $includeDisabled,
            $includeInvisible,
            $storeId
        ) + ['seedScope' => SeedCandidates::SCOPE_CATALOGUE];
    }

    /**
     * @param list<int>|null $candidateIds the only products to consider, or null for the catalogue
     * @param list<int> $assignedIds
     * @return array{
     *     items: list<array{
     *         id: int, sku: string, name: string, price: float|null, thumbnail: string,
     *         type_id: string, status: int, visibility: int, assigned: bool,
     *         qty: float|null, in_stock: bool
     *     }>,
     *     total: int, page: int, pageSize: int
     * }
     */
    private function query(
        string $query,
        ?array $candidateIds,
        int $page,
        int $pageSize,
        array $assignedIds,
        bool $includeAssigned,
        bool $includeDisabled,
        bool $includeInvisible,
        int $storeId
    ): array {
        $page = max(1, $page);
        $pageSize = max(1, $pageSize);

        $collection = $this->collectionFactory->create();
        $collection->setStoreId($storeId);
        $collection->addAttributeToSelect(['name', 'sku', 'price', 'thumbnail', 'status', 'visibility']);

        if ($query !== '') {
            $collection->addAttributeToFilter([
                ['attribute' => 'name', 'like' => '%' . $query . '%'],
                ['attribute' => 'sku', 'like' => '%' . $query . '%'],
            ]);
        }

        // Narrowing to a neighbourhood is a filter on the same query rather than
        // a second one, so a seeded result honours the include switches, the
        // store scope and the count exactly as a typed search does.
        if ($candidateIds !== null) {
            $collection->addIdFilter($candidateIds);
        }

        if (!$includeAssigned && $assignedIds !== []) {
            $collection->addFieldToFilter('entity_id', ['nin' => $assignedIds]);
        }

        if (!$includeDisabled) {
            $collection->addAttributeToFilter('status', ['eq' => Status::STATUS_ENABLED]);
        }

        if (!$includeInvisible) {
            $collection->addAttributeToFilter('visibility', ['in' => [
                Visibility::VISIBILITY_IN_CATALOG,
                Visibility::VISIBILITY_BOTH,
            ]]);
        }

        // Count before paging. A search that says "24 of 24" when there are 900
        // matches is how a merchandiser concludes a product does not exist.
        $total = $collection->getSize();
        $this->stock->join($collection);

        $collection->setPageSize($pageSize);
        $collection->setCurPage($page);
        $collection->setOrder('entity_id', 'DESC');

        $assigned = array_flip($assignedIds);

        $items = [];
        foreach ($collection as $product) {
            $id = (int) $product->getId();
            $stock = $this->stock->read($product);
            $items[] = [
                'id' => $id,
                'sku' => (string) $product->getSku(),
                'name' => $this->readableName($product->getName()),
                'price' => $product->getPrice() !== null ? (float) $product->getPrice() : null,
                'thumbnail' => $this->thumbnailResolver->resolve(
                    $product,
                    null,
                    ProductThumbnailResolver::ROLE_PICKER
                ),
                'type_id' => (string) $product->getTypeId(),
                'status' => (int) $product->getData('status'),
                'visibility' => (int) $product->getData('visibility'),
                'assigned' => isset($assigned[$id]),
                'qty' => $stock['qty'],
                'in_stock' => $stock['in_stock'],
            ];
        }

        $items = $this->salability->mark($items, $storeId);

        return ['items' => $items, 'total' => $total, 'page' => $page, 'pageSize' => $pageSize];
    }

    /**
     * A product name as a shopper sees it.
     *
     * Magento stores names as HTML, entities included — sample data ships
     * "Minerva LumaTech&trade; V-Tee" — and the storefront prints them into a
     * page, so a shopper reads "Minerva LumaTech(tm) V-Tee". These names travel
     * as JSON into Alpine's `x-text`, which sets textContent and parses nothing,
     * so the merchant was reading the entity itself while the shopper read the
     * symbol. Decoding here makes the two agree.
     *
     * Safe precisely because of where it lands: textContent never interprets
     * markup, so decoding cannot turn a name into an element. Nothing in this
     * module may render one of these as HTML.
     */
    private function readableName(?string $name): string
    {
        return html_entity_decode((string) $name, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }
}
