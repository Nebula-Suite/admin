<?php

declare(strict_types=1);

namespace Nebula\Merchandiser\Controller\Adminhtml\Merchandiser;

use Magento\Backend\App\Action\Context;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\Controller\Result\JsonFactory;
use Magento\Framework\Exception\LocalizedException;
use Psr\Log\LoggerInterface;
use Nebula\Merchandiser\Controller\Adminhtml\AbstractJsonAction;
use Nebula\Merchandiser\Model\Assignment\Reader;
use Nebula\Merchandiser\Model\Assignment\Writer;
use Nebula\Merchandiser\Model\Index\StorefrontFreshness;
use Nebula\Merchandiser\Model\Strategy\StrategyPool;

/**
 * Whole-category operations. `nebula/merchandiser/bulk`.
 *
 * Two so far, and both go through {@see Writer::apply()} like every other
 * write, so there is still exactly one place that can delete an assignment.
 *
 * - `normalise` compacts positions to a dense 1..n in their current order.
 *   Magento leaves duplicates and zeroes behind, and the sample data ships
 *   categories with negative positions, so without this the visible order
 *   depends on the database's tie-breaking rather than on a person's choice.
 * - `strategy` applies an ordering strategy to the whole category. With only
 *   the free package installed that is `manual`, which is the identity
 *   function; Nebula Pro adds the rest through the same pool.
 *
 * Neither adds or removes a product. A bulk action reorders what is there.
 *
 * Both work on the order of the scope the request names: in a store view that
 * can have an order of its own, the store view's order is what gets renumbered
 * or reordered, and the global order is left as it was.
 */
class Bulk extends AbstractJsonAction implements HttpPostActionInterface
{
    public function __construct(
        Context $context,
        JsonFactory $jsonFactory,
        LoggerInterface $logger,
        private readonly Writer $writer,
        private readonly StorefrontFreshness $freshness,
        private readonly Reader $reader,
        private readonly StrategyPool $strategies
    ) {
        parent::__construct($context, $jsonFactory, $logger);
    }

    protected function handle(): array
    {
        $body = $this->jsonBody();
        $categoryId = (int) ($body['category_id'] ?? $this->getRequest()->getParam('category_id'));
        $operation = (string) ($body['operation'] ?? '');

        $written = match ($operation) {
            'normalise' => $this->writer->normalise($categoryId, $this->storeId()),
            'strategy' => $this->applyStrategy(
                $categoryId,
                (string) ($body['strategy'] ?? ''),
                $this->storeId()
            ),
            default => throw new LocalizedException(__('Unknown merchandising operation "%1".', $operation)),
        };

        // Renumber and the ordering strategies rewrite positions exactly as a
        // drag does, so they owe the merchant the same answer about when a
        // shopper sees it.
        return ['written' => $written, 'storefront' => $this->freshness->report()];
    }

    /**
     * @return array{written: int, removed: int, total: int}
     * @throws LocalizedException
     */
    private function applyStrategy(int $categoryId, string $strategy, int $storeId): array
    {
        // The scope's own order, not the global one: Manual keeps the order the
        // merchant is looking at, and every other strategy breaks ties by it.
        $ids = array_keys($this->reader->scopedPositions($categoryId, $storeId));
        $ordered = $this->strategies->order($strategy, $ids, $categoryId, $storeId);

        $positions = [];
        $next = 1;
        foreach ($ordered as $productId) {
            $positions[$productId] = $next++;
        }

        return $this->writer->apply($categoryId, ['moved' => $positions], $storeId);
    }
}
