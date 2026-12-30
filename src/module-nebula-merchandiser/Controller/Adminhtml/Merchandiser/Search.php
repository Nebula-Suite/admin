<?php

declare(strict_types=1);

namespace Nebula\Merchandiser\Controller\Adminhtml\Merchandiser;

use Magento\Backend\App\Action\Context;
use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\Controller\Result\JsonFactory;
use Psr\Log\LoggerInterface;
use Nebula\Merchandiser\Controller\Adminhtml\AbstractJsonAction;
use Nebula\Merchandiser\Model\Assignment\Reader;
use Nebula\Merchandiser\Model\Card\CardBadgePool;
use Nebula\Merchandiser\Model\Preference\UserPreferences;
use Nebula\Merchandiser\Model\Search\ProductFinder;
use Nebula\Merchandiser\Model\Search\SeedCandidates;

/**
 * Product search for adding to a category. `nebula/merchandiser/search`.
 *
 * Three answers, not one, and the branch is the length of the query.
 *
 * **Nothing typed** seeds the picker from the category's neighbourhood rather
 * than handing back page 1 of the whole catalogue ordered by entity id, which
 * on a stock sample install is 1181 products with no relationship to the
 * category being merchandised. The seed carries a `notice` naming the set it
 * chose, because a merchant reading a short list with no explanation concludes
 * the catalogue is small rather than that a filter is on.
 *
 * **Something typed, but shorter than the configured minimum**, returns nothing
 * rather than everything. The minimum exists to stop a single keystroke asking
 * the database for the whole catalogue, and answering "here is the whole
 * catalogue" would defeat it precisely when it matters. The response says which
 * minimum applied, so the client can explain itself rather than looking broken.
 *
 * **A query at or over the minimum** searches the whole catalogue, seeding
 * included. Narrowing the search as well as the seed would break the one thing
 * search is for: finding the product that is not here yet.
 */
class Search extends AbstractJsonAction implements HttpGetActionInterface
{
    public function __construct(
        Context $context,
        JsonFactory $jsonFactory,
        LoggerInterface $logger,
        private readonly ProductFinder $finder,
        private readonly Reader $reader,
        private readonly UserPreferences $preferences,
        private readonly CardBadgePool $badgePool
    ) {
        parent::__construct($context, $jsonFactory, $logger);
    }

    protected function handle(): array
    {
        $effective = $this->preferences->effective();
        $query = trim((string) $this->getRequest()->getParam('q', ''));
        $minLength = $effective['search_min_query_length'];

        // `limit` is the shared picker's name for a page size; `page_size` is
        // this module's. Accept both so the endpoint fits the picker's contract
        // without the picker having to learn a second one.
        $requested = (int) ($this->getRequest()->getParam('limit')
            ?: $this->getRequest()->getParam('page_size', 0));
        $pageSize = $requested > 0 ? $requested : $effective['page_size'];
        $page = max(1, (int) $this->getRequest()->getParam('page', 1));

        if ($query !== '' && mb_strlen($query) < $minLength) {
            return [
                'items' => [],
                'total' => 0,
                'page' => 1,
                'pageSize' => $pageSize,
                'hasMore' => false,
                'minQueryLength' => $minLength,
                'tooShort' => true,
                'seedScope' => null,
                'notice' => '',
            ];
        }

        $categoryId = $this->categoryId();
        $assignedIds = array_keys($this->reader->positions($categoryId));

        $result = $query === ''
            ? $this->finder->seed(
                $categoryId,
                $page,
                $pageSize,
                $assignedIds,
                $effective['search_include_assigned'],
                $effective['search_include_disabled'],
                $effective['search_include_invisible'],
                $this->storeId()
            )
            : $this->finder->search(
                $query,
                $page,
                $pageSize,
                $assignedIds,
                $effective['search_include_assigned'],
                $effective['search_include_disabled'],
                $effective['search_include_invisible'],
                $this->storeId()
            );

        $scope = $result['seedScope'] ?? null;
        unset($result['seedScope']);

        // A picked row becomes a card as it is, so it carries the card's badges.
        $badges = $this->badgePool->forPage(array_column($result['items'], 'id'), $categoryId, $this->storeId());
        foreach ($result['items'] as &$item) {
            $item['badges'] = $badges[$item['id']] ?? [];
        }
        unset($item);

        return $result + [
            // The picker's "Load more" is driven by `hasMore`, not by a total.
            'hasMore' => ($page * $pageSize) < $result['total'],
            'minQueryLength' => $minLength,
            'tooShort' => false,
            'seedScope' => $scope,
            'notice' => $scope === null ? '' : $this->notice($scope, (int) $result['total']),
        ];
    }

    /**
     * What the picker says above a seeded result. Every wording names the way
     * out, because the seed is the one state where the picker is showing less
     * than the catalogue and the merchant has not asked it to.
     */
    private function notice(string $scope, int $total): string
    {
        return match ($scope) {
            SeedCandidates::SCOPE_SUBCATEGORIES => (string) __(
                'Showing %1 products from this category\'s subcategories. '
                . 'Type to search the whole catalogue.',
                $total
            ),
            SeedCandidates::SCOPE_BRANCH => (string) __(
                'Showing %1 products from the surrounding categories. '
                . 'Type to search the whole catalogue.',
                $total
            ),
            default => (string) __(
                'Nothing nearby to suggest, so this is the newest of %1 products in the catalogue. '
                . 'Type to search.',
                $total
            ),
        };
    }
}
