<?php

declare(strict_types=1);

namespace Nebula\Theme\Model\OptionSource;

use Magento\Catalog\Model\ResourceModel\Category\CollectionFactory;
use Magento\Framework\Data\OptionSourceInterface;

/**
 * Every category, labelled with its full path, for the product grid's category
 * filter. Registered as `nebula.catalog.category_path`.
 *
 * The label carries the hierarchy because nothing else can:
 * {@see \Nebula\Component\Model\OptionSourceResolver::toLabelMap()}
 * flattens nested option groups and strips the indentation vendor sources pad
 * their labels with, so a filter select receives a flat `value => label` map
 * whatever shape it was given. Two categories called "Tops" under Men and
 * Women would then be one indistinguishable pair of options. "Men / Tops" and
 * "Women / Tops" survive the flattening intact.
 */
class CategoryPathOptions implements OptionSourceInterface
{
    /**
     * Between a parent and its child in a path label. Spaced, because
     * "Men/Tops" reads as one word at filter-dropdown size.
     *
     * @var string
     */
    private const SEPARATOR = ' / ';

    /** @var array<int, string>|null */
    private ?array $labels = null;

    /** @var array<int, string> */
    private array $names = [];

    /** @var array<int, list<int>> Child ids per parent id, from the same walk. */
    private array $children = [];

    /**
     * @param \Magento\Catalog\Model\ResourceModel\Category\CollectionFactory $collectionFactory
     */
    public function __construct(
        private readonly CollectionFactory $collectionFactory
    ) {
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    public function toOptionArray(): array
    {
        $rows = [];
        foreach ($this->getLabels() as $id => $label) {
            $rows[] = ['value' => (string) $id, 'label' => $label];
        }

        return $rows;
    }

    /**
     * Category id to path label, in tree order, memoised for the request.
     *
     * Shared with {@see \Nebula\Theme\Model\Product\CategoryNameMap} so
     * the filter dropdown and the Categories column read one set of names from
     * one query, rather than each loading the tree for itself.
     *
     * @return array<int, string>
     */
    public function getLabels(): array
    {
        if ($this->labels !== null) {
            return $this->labels;
        }

        $collection = $this->collectionFactory->create();
        $collection->addAttributeToSelect('name')
            ->addFieldToFilter('level', ['gt' => 0])
            ->setOrder('position', 'ASC');

        $parents = [];

        foreach ($collection as $category) {
            $id = (int) $category->getId();
            $parentId = (int) $category->getParentId();

            $this->names[$id] = (string) $category->getName();
            $parents[$id] = $parentId;
            $this->children[$parentId][] = $id;
        }

        $names = $this->names;
        $children = $this->children;
        $labels = [];
        foreach ($names as $id => $name) {
            // A category whose parent is not in the set starts a path. That is
            // the store roots, whose parent is the tree root at level 0, and it
            // is also any category orphaned by a broken path — see
            // Nebula\Grid\Console\Command\FixCategoryTree, which exists
            // because that happens. Treating both the same way means a damaged
            // tree loses its nesting, not its categories.
            if (!isset($names[$parents[$id]])) {
                $this->walk($id, '', $names, $children, $labels);
            }
        }

        return $this->labels = $labels;
    }

    /**
     * Category id to its own name, without the path, from the same load.
     *
     * The Categories column renders these rather than the paths: a cell holding
     * three four-segment paths is unreadable at table width, and the column is a
     * summary. The dropdown, where the choice has to be exact, keeps the paths.
     *
     * @return array<int, string>
     */
    public function getNames(): array
    {
        $this->getLabels();

        return $this->names;
    }

    /**
     * A category and everything under it.
     *
     * What "in Women" means to an admin. It deliberately ignores `is_anchor`:
     * that flag decides whether a *storefront* category page rolls its
     * children's products up, and tying an admin filter to it makes the
     * filter's answer change when someone edits a display setting. Measured on
     * the Luma sample data, which is what makes the point: Men and Women are
     * non-anchor containers holding no products directly, so Magento's own
     * anchor-aware `addCategoryFilter()` returns nothing for them, on the
     * storefront and in the admin alike. 982 products live under Men.
     *
     * An id the tree does not know comes back as itself, so a filter on a
     * deleted category matches nothing rather than everything.
     *
     * @param int $categoryId
     * @return list<int>
     */
    public function getSubtreeIds(int $categoryId): array
    {
        $this->getLabels();

        $ids = [];
        $queue = [$categoryId];

        while ($queue !== []) {
            $id = array_pop($queue);
            // Same guard, same reason as the label walk: the path column is
            // merchant data repaired by a console command, so it is not always
            // a tree, and a cycle here would loop until the process died.
            if (isset($ids[$id])) {
                continue;
            }
            $ids[$id] = true;

            foreach ($this->children[$id] ?? [] as $childId) {
                $queue[] = $childId;
            }
        }

        return array_map('intval', array_keys($ids));
    }

    /**
     * Depth-first from one category, building each label from its parent's.
     *
     * @param array<int, string> $names
     * @param array<int, list<int>> $children
     * @param array<int, string> $labels
     */
    private function walk(int $id, string $prefix, array $names, array $children, array &$labels): void
    {
        // A cycle in the path column would otherwise recurse until the process
        // dies. The tree is merchant data repaired by a console command, so it
        // is not always a tree.
        if (isset($labels[$id])) {
            return;
        }

        $label = $prefix === '' ? $names[$id] : $prefix . self::SEPARATOR . $names[$id];
        $labels[$id] = $label;

        foreach ($children[$id] ?? [] as $childId) {
            $this->walk($childId, $label, $names, $children, $labels);
        }
    }
}
