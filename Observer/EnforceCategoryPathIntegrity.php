<?php

declare(strict_types=1);

namespace Nebula\Grid\Observer;

use Magento\Framework\Event\Observer;
use Magento\Framework\Event\ObserverInterface;
use Psr\Log\LoggerInterface;
use Nebula\Grid\Model\Category\TreeIntegrity;

/**
 * Keep a category save from moving the category.
 *
 * `Category::move()` is the only legitimate re-parent: it calls `changeParent()` on the resource
 * directly and dispatches `catalog_category_move_before/after`, so it never reaches this event.
 * Verified in 2.4.9 against `Model/Category::move()`. That makes the rule here exact rather than a
 * heuristic — **a `parent_id` that changes on the way through a save is wrong by construction**, and
 * can be put back rather than merely complained about.
 *
 * It used to be complained about. This observer logged "category N is being re-parented to root" and
 * let the write through, while silently repairing the `path` that the same save had also mangled.
 * Half a fix is what made OPEN-WAVES D26 invisible for so long: the rescued path kept the tree
 * rendering, so nothing looked wrong, while `parent_id` quietly went to the root on every save. And
 * because the path repair derives from `parent_id`, the *next* save of a damaged row would have
 * rewritten the path to match the bad parent and cascaded to its children. The alarm was accurate,
 * it was written in plain words, and nobody read it — so this no longer relies on being read.
 *
 * Programmatic `$category->setParentId(x)->save()` is reverted too. That code was already broken:
 * a bare save updates neither `path` nor `level` nor the parents' children counts, which is why
 * Magento has `move()`. Reverting it is closer to what the caller meant than letting a half-move
 * land, and it is logged either way.
 */
class EnforceCategoryPathIntegrity implements ObserverInterface
{
    public function __construct(
        private readonly TreeIntegrity $treeIntegrity,
        private readonly LoggerInterface $logger
    ) {
    }

    public function execute(Observer $observer): void
    {
        $category = $observer->getEvent()->getData('category')
            ?? $observer->getEvent()->getData('data_object');
        if ($category === null) {
            return;
        }

        $id = (int) $category->getId();
        if ($id <= 1) {
            return; // New category (no id yet) or the tree root — leave both to Magento.
        }

        $this->enforceStoredPosition($category, $id);
    }

    /**
     * A save may not change where a category sits — parent, path or level.
     *
     * All three are put back from the values the row was loaded with, which is the whole guard in one
     * sentence. Reverting only `parent_id` was not enough and the browser proved it: core's branch
     * also calls `setPath($parent->getPath())`, so the parent came back correct and the path still
     * went to disk as "1".
     *
     * The check that the *stored* position is itself sound matters as much as the revert. Restoring
     * from a row that is already damaged would cement the damage — which is exactly what the old
     * version of this observer did when it recomputed `path` from a `parent_id` that had drifted.
     * When the stored row is not sound the save is left alone and the repair command is named,
     * because a save is the wrong moment to be guessing at a tree.
     *
     * @param \Magento\Framework\DataObject $category
     */
    private function enforceStoredPosition($category, int $id): void
    {
        $stored = [
            'parent_id' => $category->getOrigData('parent_id'),
            'path' => $category->getOrigData('path'),
            'level' => $category->getOrigData('level'),
        ];

        // No original data means this is not a loaded row (a fresh model being saved with an id set
        // by hand, say). Nothing to restore from, so leave it to Magento.
        if ($stored['parent_id'] === null || $stored['path'] === null) {
            return;
        }

        try {
            $finding = $this->treeIntegrity->findingFor($id);
        } catch (\Throwable) {
            return; // Never block a save on the guard.
        }

        if ($finding !== null) {
            $this->logger->warning(sprintf(
                'Nebula: category %d is stored inconsistently (parent_id=%d, path="%s", level=%d) so '
                . 'its position was left exactly as it is. Run '
                . 'bin/magento nebula:catalog:fix-category-tree --dry-run.',
                $id,
                (int) $finding['parent_id'],
                (string) $finding['path'],
                (int) $finding['level']
            ));

            return;
        }

        $changed = [];
        foreach ($stored as $field => $storedValue) {
            if ((string) $category->getData($field) !== (string) $storedValue) {
                $changed[] = sprintf('%s %s -> %s', $field, $storedValue, $category->getData($field));
                $category->setData($field, $storedValue);
            }
        }

        if ($changed !== []) {
            $this->logger->warning(sprintf(
                'Nebula: refused to move category %d during a save (%s). Only Category::move() may '
                . 'move a category, and it does not reach this event, so the stored position has been '
                . 'put back. Something is posting a position it should not — see OPEN-WAVES D26.',
                $id,
                implode(', ', $changed)
            ));
        }
    }
}
