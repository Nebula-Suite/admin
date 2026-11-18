<?php

declare(strict_types=1);

namespace Nebula\Theme\Model\Selection;

use Magento\Backend\Model\UrlInterface;
use Nebula\Component\Api\V1\SelectionSourceInterface;
use Nebula\Theme\Model\OptionSource\CategoryPathOptions;

/**
 * Searchable category source for the product grid's category filter.
 *
 * Served by the generic `nebula/selection/search` endpoint under the alias
 * `catalog_category`, so a picker asks for a page of matches instead of the
 * grid shipping one `<option>` per category into every page load. A catalogue
 * with two thousand categories was two thousand options in the markup, on every
 * render, filtered or not.
 *
 * Matching is over the **path**, not the name, so "men tops" finds
 * "Default Category / Men / Tops" and never "Default Category / Women / Tops".
 * Terms may arrive in any order and the separators do not have to be typed.
 *
 * Rows carry `url`, which is what puts them in the Cmd-K palette: a row there opens the
 * category's edit page and is titled by its path, the same label the picker shows.
 */
class CategorySource implements SelectionSourceInterface
{
    /**
     * @param \Nebula\Theme\Model\OptionSource\CategoryPathOptions $categories
     * @param \Magento\Backend\Model\UrlInterface $urlBuilder
     */
    public function __construct(
        private readonly CategoryPathOptions $categories,
        private readonly UrlInterface $urlBuilder
    ) {
    }

    /**
     * One page of categories whose path matches every term in the query.
     *
     * The tree is walked once per request and filtered in PHP rather than
     * translated into SQL. A path is assembled from a category's ancestors, so
     * matching it in the database means either denormalising the path or one
     * join per level; the whole tree is a single indexed collection load, and
     * this way "men tops" can match a path whose segments the merchant never
     * typed in that order. The cost is that a very large tree is loaded per
     * search request. Revisit above a few thousand categories: match names in
     * SQL first, then resolve paths for the matched ids only.
     *
     * @param string $query
     * @param int $page
     * @param int $pageSize
     * @param array<int, string|int> $exclude
     * @return list<array{id: int, label: string, name: string, url: string}>
     */
    public function search(string $query, int $page, int $pageSize, array $exclude): array
    {
        $terms = $this->terms($query);
        $excluded = array_flip(array_map('intval', $exclude));

        $matches = [];
        foreach ($this->categories->getLabels() as $id => $path) {
            if (isset($excluded[$id])) {
                continue;
            }
            if (!$this->matches($path, $terms)) {
                continue;
            }
            $matches[] = $id;
        }

        // Paged here rather than in the loop: the caller asks for one row more
        // than it will show, to learn whether a further page exists, and a loop
        // that stopped early could not answer that.
        $offset = max(0, ($page - 1) * $pageSize);

        return $this->rows(array_slice($matches, $offset, $pageSize));
    }

    /**
     * Hydrate stored ids, so a filter that is already applied shows the
     * category's path rather than a bare number. An id that no longer resolves
     * returns nothing, which is how the filter knows to say so.
     *
     * @param array<int, string|int> $values
     * @return list<array{id: int, label: string, name: string, url: string}>
     */
    public function resolve(array $values): array
    {
        return $this->rows(array_map('intval', $values));
    }

    /**
     * Browsing the category tree is category data, whatever screen the picker
     * happens to sit on. `ProductSource` sets the same precedent: it requires
     * `Magento_Catalog::products` even when the picker is on a cart price rule.
     */
    public function getAclResource(): string
    {
        return 'Magento_Catalog::categories';
    }

    /**
     * @param array<int, int> $ids
     * @return list<array{id: int, label: string, name: string, url: string}>
     */
    private function rows(array $ids): array
    {
        $labels = $this->categories->getLabels();
        $names = $this->categories->getNames();

        $rows = [];
        foreach ($ids as $id) {
            if (!isset($labels[$id])) {
                continue;
            }
            $rows[] = [
                'id' => $id,
                'label' => $labels[$id],
                'name' => $names[$id] ?? $labels[$id],
                'url' => $this->urlBuilder->getUrl('catalog/category/edit', ['id' => $id]),
            ];
        }

        return $rows;
    }

    /**
     * @return list<string>
     */
    private function terms(string $query): array
    {
        $parts = preg_split('/\s+/u', trim($query)) ?: [];

        return array_values(array_filter($parts, static fn (string $t): bool => $t !== ''));
    }

    /**
     * Every term must start a word somewhere in the path.
     *
     * A plain substring test looks equivalent and is not: measured in the
     * browser, "men tops" returned "Default Category / Women / Tops", because
     * "Women" contains "men". A merchant typing "men" and being shown Women is
     * not a near miss, it is the wrong category, and on a filter that is a
     * wrong result set. Anchoring each term to a word start keeps "sweat" →
     * "Sweatshirts" while dropping "men" → "Women".
     *
     * @param list<string> $terms
     */
    private function matches(string $path, array $terms): bool
    {
        foreach ($terms as $term) {
            $pattern = '/(?<![\p{L}\p{N}])' . preg_quote($term, '/') . '/iu';
            if (preg_match($pattern, $path) !== 1) {
                return false;
            }
        }

        return true;
    }
}
