<?php

declare(strict_types=1);

namespace Nebula\Grid\Plugin\Catalog;

use Magento\Catalog\Model\Category;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\Exception\LocalizedException;
use Psr\Log\LoggerInterface;

/**
 * Hard guard against re-parenting a category to the tree root.
 *
 * The Nebula category sidebar reorders categories by drag and posts catalog/category/move. A client
 * bug could send a parent of 0 (the absolute tree root) or 1 (root-category level), which silently
 * turns a shop category into a root category: its URL changes and it drops out of the storefront
 * menu. Re-parenting to root is never a legitimate move outcome — root categories are created via
 * "Add Root Category" / save, not move — so we reject it at the model layer. This is defense in depth
 * that holds even if the client-side drag isolation regresses.
 *
 * @see \Nebula\Grid\Observer\EnforceCategoryPathIntegrity
 */
class GuardCategoryMove
{
    public function __construct(
        private readonly ResourceConnection $resourceConnection,
        private readonly LoggerInterface $logger
    ) {
    }

    /**
     * @param int|string $parentId
     * @param int|string|null $afterCategoryId
     */
    public function beforeMove(Category $subject, $parentId, $afterCategoryId = null): void
    {
        $newParentId = (int) $parentId;

        if ($newParentId <= 1) {
            $this->reject($subject, $newParentId, 'the target parent is the tree root');
        }

        if (!$this->parentExists($newParentId)) {
            $this->reject($subject, $newParentId, 'the target parent does not exist');
        }
    }

    private function parentExists(int $parentId): bool
    {
        $connection = $this->resourceConnection->getConnection();
        $table = $this->resourceConnection->getTableName('catalog_category_entity');
        $select = $connection->select()
            ->from($table, 'entity_id')
            ->where('entity_id = ?', $parentId)
            ->limit(1);

        return (bool) $connection->fetchOne($select);
    }

    private function reject(Category $subject, int $parentId, string $reason): never
    {
        $this->logger->warning(sprintf(
            'Nebula: blocked move of category %d to parent %d (%s).',
            (int) $subject->getId(),
            $parentId,
            $reason
        ));

        throw new LocalizedException(
            __('This category cannot be moved here. Re-parenting a category to the root level is not allowed.')
        );
    }
}
